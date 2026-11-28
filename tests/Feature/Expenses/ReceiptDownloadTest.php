<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Models\ExpenseCenter;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Support\ReceiptFiles;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\Tenancy\Support\RoutePermissions;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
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
    $this->office = WorkCenter::factory()->for($this->tenant)->create();
    ExpenseCenter::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->office->id]);
    $this->boss = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Beto Ruiz', 'work_center_id' => $this->office->id]);
    $this->ana = Employee::factory()->reportingTo($this->boss)->create(['name' => 'Ana Solís', 'work_center_id' => $this->office->id]);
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

dataset('receipt kinds', [
    'the XML, never as XML a browser would show' => ['xml', 'xml', 'application/octet-stream'],
    'the PDF' => ['pdf', 'pdf', 'application/pdf'],
    'a JPEG photo' => ['photo', 'jpg', 'image/jpeg'],
    'a PNG photo' => ['photo', 'png', 'image/png'],
]);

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
})->with('receipt kinds');

it('shows a PDF or a photo inside the review of the panel when asked inline: framed only by its own origin, still audited', function (string $kind, string $extension, string $type): void {
    $line = receiptLine($this->request, [$kind => $extension]);
    $this->actingAs(memberOf($this->tenant, TenantRole::Accounting));

    $response = $this->get(route('tenant.expenses.lines.file', [$this->tenant, $this->request->id, $line->id, $kind, 'inline' => 1]));

    $short = substr($line->id, 0, 8);
    $response->assertOk()
        ->assertHeader('Content-Type', $type)
        ->assertHeader('Content-Disposition', "inline; filename=\"comprobante-{$short}.{$extension}\"")
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertHeader('Content-Security-Policy', "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; frame-ancestors 'self'");
    expect($response->streamedContent())->toBe("contenido {$kind}")
        ->and(AuditEntry::query()->where('event', 'expenses.receipt_viewed')->sole()->metadata)->toEqual(['line_id' => $line->id, 'kind' => $kind]);
})->with([
    'the PDF' => ['pdf', 'pdf', 'application/pdf'],
    'a JPEG photo' => ['photo', 'jpg', 'image/jpeg'],
    'a PNG photo' => ['photo', 'png', 'image/png'],
]);

it('never shows the XML inline: it leaves as a file to keep, framed by nobody', function (): void {
    $this->actingAs(memberOf($this->tenant, TenantRole::Accounting));

    $response = $this->get(route('tenant.expenses.lines.file', [$this->tenant, $this->request->id, $this->line->id, 'xml', 'inline' => 1]));

    assertReceipt($response, $this->line, 'xml', 'application/octet-stream');
    $response->assertHeader('X-Frame-Options', 'DENY');
});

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

it('lets the person and the manager who has the request download its receipts from the portal, without a new proof', function (): void {
    expect(route('portal.expenses.lines.file', ['acme', 'r1', 'l1', 'kind' => 'pdf'], absolute: false))->toBe('/me/acme/expenses/requests/r1/lines/l1/file?kind=pdf')
        ->and(route('portal.expenses.team.file', ['acme', 'r1', 'l1', 'kind' => 'pdf'], absolute: false))->toBe('/me/acme/expenses/team/r1/lines/l1/file?kind=pdf');

    foreach (['portal.expenses.lines.file', 'portal.expenses.team.file'] as $name) {
        expect(Route::getRoutes()->getByName($name)?->gatherMiddleware())->toContain('throttle:portal-views')->not->toContain('worker.proof');
    }
});

it('serves the person each kind of receipt of their own request as an attachment of its own type', function (string $kind, string $extension, string $type): void {
    $line = receiptLine($this->request, [$kind => $extension]);
    $slug = asPerson($this->ana->id);

    $response = $this->get(route('portal.expenses.lines.file', [$slug, $this->request->id, $line->id, 'kind' => $kind]));

    assertReceipt($response, $line, $extension, $type);
    expect($response->streamedContent())->toBe("contenido {$kind}")
        ->and(AuditEntry::query()->exists())->toBeFalse();
})->with('receipt kinds');

it('serves the manager who has the request each kind of its receipts as an attachment of its own type', function (string $kind, string $extension, string $type): void {
    $this->request->update(['status' => RequestStatus::AwaitingManager, 'approver_employee_id' => $this->boss->id]);
    $line = receiptLine($this->request, [$kind => $extension]);
    $slug = asPerson($this->boss->id);

    $response = $this->get(route('portal.expenses.team.file', [$slug, $this->request->id, $line->id, 'kind' => $kind]));

    assertReceipt($response, $line, $extension, $type);
    expect($response->streamedContent())->toBe("contenido {$kind}");
})->with('receipt kinds');

it('answers 404 in the portal to whoever may not see a receipt, never saying it exists', function (Closure $address): void {
    $this->request->update(['status' => RequestStatus::AwaitingManager, 'approver_employee_id' => $this->boss->id]);

    $this->get($address($this))->assertNotFound();
})->with([
    'another person, as their own' => [fn ($test) => route('portal.expenses.lines.file', [asPerson(Employee::factory()->create(['tenant_id' => $test->tenant->id, 'work_center_id' => $test->office->id])->id), $test->request->id, $test->line->id, 'kind' => 'pdf'])],
    'another manager, as their team' => [fn ($test) => route('portal.expenses.team.file', [asPerson(Employee::factory()->create(['tenant_id' => $test->tenant->id])->id), $test->request->id, $test->line->id, 'kind' => 'pdf'])],
    'the person, as their team' => [fn ($test) => route('portal.expenses.team.file', [asPerson($test->ana->id), $test->request->id, $test->line->id, 'kind' => 'pdf'])],
    'the manager, as their own' => [fn ($test) => route('portal.expenses.lines.file', [asPerson($test->boss->id), $test->request->id, $test->line->id, 'kind' => 'pdf'])],
    'the manager, once it left them' => [function ($test) {
        $test->request->update(['status' => RequestStatus::AwaitingAccounting, 'approver_employee_id' => null]);

        return route('portal.expenses.team.file', [asPerson($test->boss->id), $test->request->id, $test->line->id, 'kind' => 'pdf']);
    }],
    'the person, a line of another request' => [fn ($test) => route('portal.expenses.lines.file', [asPerson($test->ana->id), ExpenseRequest::factory()->create(['tenant_id' => $test->tenant->id, 'employee_id' => $test->ana->id])->id, $test->line->id, 'kind' => 'pdf'])],
    'the manager, a line of another request' => [fn ($test) => route('portal.expenses.team.file', [asPerson($test->boss->id), expenseRequestFor($test->ana, $test->boss)->id, $test->line->id, 'kind' => 'pdf'])],
    'the person, a kind that is not one' => [fn ($test) => route('portal.expenses.lines.file', [asPerson($test->ana->id), $test->request->id, $test->line->id, 'kind' => 'exe'])],
    'the person, a kind given as a list' => [fn ($test) => route('portal.expenses.lines.file', [asPerson($test->ana->id), $test->request->id, $test->line->id, 'kind' => ['pdf']])],
    'the manager, a kind given as a list' => [fn ($test) => route('portal.expenses.team.file', [asPerson($test->boss->id), $test->request->id, $test->line->id, 'kind' => ['pdf']])],
    'the person, without a kind' => [fn ($test) => route('portal.expenses.lines.file', [asPerson($test->ana->id), $test->request->id, $test->line->id])],
    'the person, a kind the line does not have' => [fn ($test) => route('portal.expenses.lines.file', [asPerson($test->ana->id), $test->request->id, receiptLine($test->request, ['pdf' => 'pdf'])->id, 'kind' => 'photo'])],
]);

// Final ruling #1: a center with Gastos off keeps the person's own requests theirs, receipts included.
it('serves the person a receipt of their own request after their center switched Gastos off', function (): void {
    ExpenseCenter::query()->delete();
    $line = receiptLine($this->request, ['pdf' => 'pdf']);

    $this->get(route('portal.expenses.lines.file', [asPerson($this->ana->id), $this->request->id, $line->id, 'kind' => 'pdf']))->assertOk();
});

it('answers 404 to a receipt of another company, through the portal of a person of that company', function (): void {
    $this->request->update(['status' => RequestStatus::AwaitingManager, 'approver_employee_id' => $this->boss->id]);
    $other = Tenant::factory()->create(['slug' => 'other']);
    $center = WorkCenter::factory()->for($other)->create();
    ExpenseCenter::factory()->create(['tenant_id' => $other->id, 'work_center_id' => $center->id]);
    $stranger = Employee::factory()->create(['tenant_id' => $other->id, 'work_center_id' => $center->id]);
    $slug = asPerson($stranger->id);

    $this->get(route('portal.expenses.lines.file', [$slug, $this->request->id, $this->line->id, 'kind' => 'pdf']))->assertNotFound();
    $this->get(route('portal.expenses.team.file', [$slug, $this->request->id, $this->line->id, 'kind' => 'pdf']))->assertNotFound();
});

/** A request of the person waiting for their manager, without lines. */
function expenseRequestFor(Employee $person, Employee $manager): ExpenseRequest
{
    return ExpenseRequest::factory()->create(['tenant_id' => $person->tenant_id, 'employee_id' => $person->id, 'approver_employee_id' => $manager->id]);
}
