<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Http\Requests\InvoiceLookupRequest;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\ExpenseDraft;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Support\RoutePermissions;
use Illuminate\Support\Facades\Route;

mutates(InvoiceLookupRequest::class);

// «Buscar factura por folio» in the panel (C-08): accounting, or the owner who holds it, types the folio fiscal of an invoice
// refused as someone else's and is told who has it, as JSON; a folio that is not one is refused on its field before anything
// is read or audited.

beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create(['slug' => 'acme']);
    workIn($this->tenant);
    $this->travelTo('2026-11-05 18:00:00');
    $this->ana = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Ana Solís']);
    $this->taxi = ExpenseCategory::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->carla = accountantOf($this->tenant);
    $this->url = route('tenant.expenses.invoices.lookup', $this->tenant);
});

it('lets only accounting, or the owner who holds it, look an invoice up', function (): void {
    expect(RoutePermissions::for('tenant.expenses.invoices.lookup'))->toBe('approve-expenses-accounting')
        ->and(Route::getRoutes()->getByName('tenant.expenses.invoices.lookup')?->gatherMiddleware())->toContain('throttle:expenses-invoice-lookup');

    $this->actingAs(memberOf($this->tenant, TenantRole::Owner))->postJson($this->url, ['folio' => '5F8E2A1C-3B4D-4E6F-9A7B-1C2D3E4F5A6B'])->assertOk();
});

it('keeps whoever only views or manages Gastos from looking an invoice up', function (TenantRole $role): void {
    $this->actingAs(memberOf($this->tenant, $role))->postJson($this->url, ['folio' => '5F8E2A1C-3B4D-4E6F-9A7B-1C2D3E4F5A6B'])->assertForbidden();

    expect(AuditEntry::query()->count())->toBe(0);
})->with([TenantRole::Viewer, TenantRole::Hr]);

it('says in which request an invoice is, who asked for it and which receipt it is, and nothing of the expense', function (): void {
    $request = ExpenseRequest::factory()->reimbursement()->status(RequestStatus::InReview)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    ExpenseLine::factory()->invoiced('5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b')->create(['tenant_id' => $this->tenant->id, 'request_id' => $request->id, 'category_id' => $this->taxi->id, 'description' => 'Taxi al aeropuerto']);

    $this->actingAs($this->carla)->postJson($this->url, ['folio' => '5F8E2A1C-3B4D-4E6F-9A7B-1C2D3E4F5A6B'])
        ->assertOk()
        ->assertExactJson(['found' => 'request', 'requestId' => $request->id, 'name' => 'Ana Solís', 'kindLabel' => 'Reembolso', 'statusLabel' => 'En revisión', 'line' => 1]);
});

it('says in whose «Por enviar» an invoice is and since when, never which expense nor its amount', function (): void {
    $draft = ExpenseDraft::factory()->invoiced('5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b')->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'category_id' => $this->taxi->id, 'created_at' => '2026-11-02 18:00:00']);

    $this->actingAs($this->carla)->postJson($this->url, ['folio' => '5F8E2A1C-3B4D-4E6F-9A7B-1C2D3E4F5A6B'])
        ->assertOk()
        ->assertExactJson(['found' => 'draft', 'name' => 'Ana Solís', 'since' => '2026-11-02'])
        ->assertDontSee($draft->id)
        ->assertDontSee($this->ana->id);
});

it('answers an invoice of another company exactly as one nobody has', function (): void {
    $nobody = $this->actingAs($this->carla)->postJson($this->url, ['folio' => '5F8E2A1C-3B4D-4E6F-9A7B-1C2D3E4F5A6B'])->assertOk()->getContent();
    ExpenseLine::factory()->invoiced('5F8E2A1C-3B4D-4E6F-9A7B-1C2D3E4F5A6B')->create();
    ExpenseDraft::factory()->invoiced('5F8E2A1C-3B4D-4E6F-9A7B-1C2D3E4F5A6B')->create();

    $other = $this->postJson($this->url, ['folio' => '5F8E2A1C-3B4D-4E6F-9A7B-1C2D3E4F5A6B'])->assertOk()->getContent();

    expect($other)->toBe($nobody)->toBe('{"found":"none"}');
});

it('trusts no company but the one of the address: another company\'s is a 404', function (): void {
    $other = Tenant::factory()->create(['slug' => 'globex']);

    $this->actingAs($this->carla)->postJson(route('tenant.expenses.invoices.lookup', $other), ['folio' => '5F8E2A1C-3B4D-4E6F-9A7B-1C2D3E4F5A6B', 'tenant_id' => $other->id])->assertNotFound();

    expect(AuditEntry::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('reads the folio as typed: in small letters, with spaces around it and inside', function (): void {
    ExpenseDraft::factory()->invoiced('5F8E2A1C-3B4D-4E6F-9A7B-1C2D3E4F5A6B')->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'category_id' => $this->taxi->id]);

    $this->actingAs($this->carla)->postJson($this->url, ['folio' => '  5f8e2a1c-3b4d-4e6f- 9a7b-1c2d3e4f5a6b '])->assertOk()->assertJson(['found' => 'draft']);
});

it('refuses on its field a folio that is not one, before reading or auditing anything', function (mixed $folio, string $message): void {
    $this->actingAs($this->carla)->postJson($this->url, ['folio' => $folio])
        ->assertUnprocessable()
        ->assertExactJson(['message' => $message, 'errors' => ['folio' => [$message]]]);

    expect(AuditEntry::query()->count())->toBe(0);
})->with([
    'none' => [null, 'El campo folio fiscal es obligatorio.'],
    'not a text' => [[1], 'El campo folio fiscal debe ser una cadena de texto.'],
    'without its dashes' => ['5F8E2A1C3B4D4E6F9A7B1C2D3E4F5A6B', 'Escribe el folio fiscal (UUID) completo, como 5F8E2A1C-3B4D-4E6F-9A7B-1C2D3E4F5A6B.'],
    'the series and folio of the invoice' => ['A-1234', 'Escribe el folio fiscal (UUID) completo, como 5F8E2A1C-3B4D-4E6F-9A7B-1C2D3E4F5A6B.'],
    '51 characters with spaces inside' => ['5F8E2A1C'.str_repeat(' ', 15).'-3B4D-4E6F-9A7B-1C2D3E4F5A6B', 'El campo folio fiscal no debe tener más de 50 caracteres.'],
]);

it('takes a folio of 50 characters with its spaces inside', function (): void {
    $this->actingAs($this->carla)->postJson($this->url, ['folio' => '5F8E2A1C'.str_repeat(' ', 14).'-3B4D-4E6F-9A7B-1C2D3E4F5A6B'])->assertOk()->assertExactJson(['found' => 'none']);
});

it('lets each person look up 30 folios a minute, whatever the others do', function (): void {
    for ($attempt = 1; $attempt <= 30; $attempt++) {
        $this->actingAs($this->carla)->postJson($this->url, ['folio' => 'A-1234'])->assertUnprocessable();
    }

    $this->actingAs($this->carla)->postJson($this->url, ['folio' => '5F8E2A1C-3B4D-4E6F-9A7B-1C2D3E4F5A6B'])->assertTooManyRequests();
    $this->actingAs(memberOf($this->tenant, TenantRole::Owner))->postJson($this->url, ['folio' => '5F8E2A1C-3B4D-4E6F-9A7B-1C2D3E4F5A6B'])->assertOk();
});
