<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Support\ReceiptFiles;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Support\RoutePermissions;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

mutates(ReceiptFiles::class);

beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create(['slug' => 'acme']);
    workIn($this->tenant);
    $this->travelTo('2026-11-05 18:00:00');
    Queue::fake();
    config(['filesystems.expense_files' => 'fake-expense_files']);
    Storage::fake('fake-expense_files');
    $this->boss = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Beto Ruiz']);
    $this->ana = Employee::factory()->reportingTo($this->boss)->create(['name' => 'Ana Solís']);
    $this->request = ExpenseRequest::factory()->reimbursement()->status(RequestStatus::InReview)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    $this->line = receiptLine($this->request, ['xml' => 'xml', 'pdf' => 'pdf', 'photo' => 'png']);
});

/**
 * A line of the request with a file on the disk for each kind given, at the extension given.
 *
 * @param  array<string, string>  $kinds  kind => extension
 */
function receiptLine(ExpenseRequest $request, array $kinds): ExpenseLine
{
    $paths = [];

    foreach ($kinds as $kind => $extension) {
        $paths["{$kind}_path"] = "receipts/{$request->tenant_id}/".fake()->uuid().".{$extension}";
        Storage::disk('fake-expense_files')->put($paths["{$kind}_path"], "contenido {$kind}");
    }

    $line = isset($kinds['xml']) ? ExpenseLine::factory()->invoiced(fake()->uuid()) : ExpenseLine::factory()->actual();

    return $line->create(['tenant_id' => $request->tenant_id, 'request_id' => $request->id, 'amount_cents' => 100_00, ...$paths]);
}

/** Every receipt leaves as a file to keep, never to open in the page, and is never kept by a browser or a proxy. */
function assertReceipt(TestResponse $response, ExpenseLine $line, string $extension, string $type): void
{
    $short = substr($line->id, 0, 8);

    $response->assertOk()
        ->assertHeader('Content-Type', $type)
        ->assertHeader('Content-Disposition', "attachment; filename=\"comprobante-{$short}.{$extension}\"")
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Cache-Control', 'no-store, private');
}

it('lets whoever views expenses download a receipt from the panel', function (): void {
    expect(RoutePermissions::for('tenant.expenses.lines.file'))->toBe('view-expenses')
        ->and(route('tenant.expenses.lines.file', ['acme', 'r1', 'l1', 'pdf'], absolute: false))->toBe('/admin/acme/expenses/requests/r1/lines/l1/pdf');
});

it('serves each kind of receipt from the panel as an attachment of its own type', function (string $kind, string $extension, string $type): void {
    $line = receiptLine($this->request, [$kind => $extension]);
    $this->actingAs(memberOf($this->tenant, TenantRole::Viewer));

    $response = $this->get(route('tenant.expenses.lines.file', [$this->tenant, $this->request->id, $line->id, $kind]));

    assertReceipt($response, $line, $extension, $type);
    expect($response->streamedContent())->toBe("contenido {$kind}");
})->with([
    'the XML, never as XML a browser would show' => ['xml', 'xml', 'application/octet-stream'],
    'the PDF' => ['pdf', 'pdf', 'application/pdf'],
    'a JPEG photo' => ['photo', 'jpg', 'image/jpeg'],
    'a PNG photo' => ['photo', 'png', 'image/png'],
]);

it('keeps in the audit trail who downloaded which receipt from the panel, with ids and its kind only', function (): void {
    $carla = memberOf($this->tenant, TenantRole::Accounting);
    $this->actingAs($carla)->get(route('tenant.expenses.lines.file', [$this->tenant, $this->request->id, $this->line->id, 'pdf']))->streamedContent();

    $entry = AuditEntry::query()->where('event', 'expenses.receipt_viewed')->sole();

    expect($entry->actor_id)->toBe($carla->id)
        ->and($entry->subject_id)->toBe($this->request->id)
        ->and($entry->metadata)->toEqual(['line_id' => $this->line->id, 'kind' => 'pdf']);
});

it('refuses the receipts of the panel to whoever does not view expenses', function (): void {
    $this->actingAs(memberOf($this->tenant, TenantRole::Committee))
        ->get(route('tenant.expenses.lines.file', [$this->tenant, $this->request->id, $this->line->id, 'pdf']))
        ->assertForbidden();

    expect(AuditEntry::query()->where('event', 'expenses.receipt_viewed')->exists())->toBeFalse();
});

it('answers 404 in the panel to a receipt that is not there', function (Closure $address): void {
    $this->actingAs(memberOf($this->tenant, TenantRole::Viewer))->get($address($this))->assertNotFound();

    expect(AuditEntry::query()->where('event', 'expenses.receipt_viewed')->exists())->toBeFalse();
})->with([
    'a kind the line does not have' => [fn ($test) => route('tenant.expenses.lines.file', [$test->tenant, $test->request->id, receiptLine($test->request, ['pdf' => 'pdf'])->id, 'xml'])],
    'a line of another request' => [fn ($test) => route('tenant.expenses.lines.file', [$test->tenant, ExpenseRequest::factory()->create(['tenant_id' => $test->tenant->id, 'employee_id' => $test->ana->id])->id, $test->line->id, 'pdf'])],
    'a file gone from the disk' => [function ($test) {
        Storage::disk('fake-expense_files')->delete((string) $test->line->pdf_path);

        return route('tenant.expenses.lines.file', [$test->tenant, $test->request->id, $test->line->id, 'pdf']);
    }],
    'a kind that is not one' => [fn ($test) => "/admin/acme/expenses/requests/{$test->request->id}/lines/{$test->line->id}/exe"],
]);

it('answers 404 to a receipt of another company, through its own panel', function (): void {
    $other = Tenant::factory()->create(['slug' => 'other']);

    $this->actingAs(memberOf($other, TenantRole::Hr))
        ->get(route('tenant.expenses.lines.file', [$other, $this->request->id, $this->line->id, 'pdf']))
        ->assertNotFound();
});
