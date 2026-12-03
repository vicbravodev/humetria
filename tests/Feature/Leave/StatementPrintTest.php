<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Leave\Actions\RecordStatementPrint;
use App\Modules\Leave\Models\LeaveEntitlement;
use App\Modules\Leave\Models\LeaveSetting;
use App\Modules\Leave\Models\LeaveStatement;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;

mutates(RecordStatementPrint::class, App\Modules\Leave\Http\Controllers\StatementController::class);

// The printed annual statement (LFT art. 81): one sheet with its folio, the same text as the screen and the line for who
// receives it, in the panel of RH and in the person's portal. It names the person it is about, never who printed it.

beforeEach(function (): void {
    workIn($this->tenant = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Acme']));
    $this->travelTo('2026-03-16 18:00:00');
    LeaveSetting::factory()->create(['tenant_id' => $this->tenant->id, 'tracking_since' => '2025-01-01']);
    $this->ana = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Ana Solís', 'hired_on' => '2024-03-15']);
    $period = LeaveEntitlement::factory()->withGrant()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'years_of_service' => 2, 'anniversary_on' => '2026-03-15', 'statutory_days' => 14, 'extra_days' => 2, 'premium_percent' => 30]);
    $this->statement = LeaveStatement::factory()->create(['tenant_id' => $this->tenant->id, 'leave_entitlement_id' => $period->id, 'issued_at' => '2026-03-15 18:00:00']);
    $this->panel = route('tenant.vacations.statements.print', [$this->tenant, $this->statement]);
});

/** Everything the statement says, in its order. */
function statementText(): array
{
    return ['Constancia de vacaciones', 'Ana Solís', '2 años', 'Desde el 15 de marzo de 2024', '16 días', 'Desde el 15 de marzo de 2026; dentro de los seis meses siguientes, antes del 15 de septiembre de 2026', '30 % sobre los días de vacaciones', '15 de marzo de 2026', 'Esta constancia la entrega la empresa cada año, como lo pide el artículo 81 de la Ley Federal del Trabajo.'];
}

it('prints the statement whole for RH, with the line for who receives it, and not who printed it', function (): void {
    $viewer = memberOf($this->tenant, TenantRole::Viewer);
    $viewer->update(['name' => 'Quien Imprime']);

    $this->actingAs($viewer)->get($this->panel)->assertOk()
        ->assertViewIs('leave.statement-print')
        ->assertSeeInOrder([...statementText(), 'Nombre y firma de quien recibe'])
        ->assertDontSee('Quien Imprime')
        ->assertDontSee('style="', false);

    LeaveStatement::query()->update(['acknowledged_at' => '2026-03-16 18:00:00']);
    $this->get($this->panel)->assertSee('Recibida por Ana Solís el 16 de marzo de 2026')->assertDontSee('Nombre y firma de quien recibe');
});

it('records each printing in the panel, with a folio taken from that record', function (): void {
    Log::spy();
    $hr = memberOf($this->tenant, TenantRole::Hr);

    $response = $this->actingAs($hr)->get($this->panel)->assertOk();

    $entry = AuditEntry::query()->where('event', 'leave.statement_printed')->sole();
    expect($entry->actor_id)->toBe($hr->id)->and($entry->subject_id)->toBe($this->statement->id)->and($entry->metadata)->toBe([]);
    $response->assertSee('VAC-2026-'.strtoupper(substr(str_replace('-', '', $entry->id), -8)));
    Log::shouldHaveReceived('info')->with('leave.statement_printed', ['statement_id' => $this->statement->id])->once();
});

it('is not found in the panel for a statement of another company, and forbidden without the permission', function (): void {
    $other = Tenant::factory()->create();

    $this->actingAs(memberOf($other, TenantRole::Hr))->get(route('tenant.vacations.statements.print', [$other, $this->statement]))->assertNotFound();
    $this->actingAs(memberOf($this->tenant, TenantRole::Committee))->get($this->panel)->assertForbidden();
    expect(AuditEntry::query()->where('event', 'leave.statement_printed')->count())->toBe(0);
});

it('gives the screen of the panel the address of its printed document', function (): void {
    $this->actingAs(memberOf($this->tenant, TenantRole::Hr))->get(route('tenant.vacations.statements.show', [$this->tenant, $this->statement]))
        ->assertInertia(fn (Assert $page) => $page->where('printUrl', $this->panel));
});

it('prints the statement for the person in their portal, throttled as the rest of it, and records it with no user', function (): void {
    $slug = asPerson($this->ana->id);
    $url = route('portal.vacations.statements.print', [$slug, $this->statement->id]);

    expect($url)->toEndWith("/me/acme/vacations/statements/{$this->statement->id}/print")
        ->and(Route::getRoutes()->getByName('portal.vacations.statements.print')?->gatherMiddleware())->toContain('throttle:portal-views');

    $response = $this->get($url)->assertOk()->assertViewIs('leave.statement-print')->assertSeeInOrder([...statementText(), 'Nombre y firma de quien recibe']);

    $entry = AuditEntry::query()->where('event', 'leave.statement_printed')->sole();
    expect($entry->actor_id)->toBeNull()->and($entry->subject_id)->toBe($this->statement->id)->and($entry->tenant_id)->toBe($this->tenant->id);
    $response->assertSee('VAC-2026-'.strtoupper(substr(str_replace('-', '', $entry->id), -8)));
});

it('has no printed statement of somebody else in the portal, nor without the session', function (): void {
    $slug = asPerson($this->ana->id);
    $caro = Employee::factory()->create(['tenant_id' => $this->tenant->id]);
    $other = LeaveStatement::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $caro->id, 'leave_entitlement_id' => LeaveEntitlement::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $caro->id])->id]);

    $this->get(route('portal.vacations.statements.print', [$slug, $other->id]))->assertNotFound();
    session()->flush();
    $this->get(route('portal.vacations.statements.print', [$slug, $this->statement->id]))->assertRedirect(route('worker.home', $slug));
    expect(AuditEntry::query()->where('event', 'leave.statement_printed')->count())->toBe(0);
});

it('gives the screen of the portal the address of its printed document', function (): void {
    $slug = asPerson($this->ana->id);

    $this->get(route('portal.vacations.statements.show', [$slug, $this->statement->id]))
        ->assertInertia(fn (Assert $page) => $page->where('printUrl', route('portal.vacations.statements.print', [$slug, $this->statement->id])));
});
