<?php

declare(strict_types=1);

use App\Modules\Expenses\Actions\AttachDraftReceipt;
use App\Modules\Expenses\Actions\CaptureExpense;
use App\Modules\Expenses\Actions\DecideAsManager;
use App\Modules\Expenses\Actions\DeleteDraft;
use App\Modules\Expenses\Actions\MoveDraftToAdvance;
use App\Modules\Expenses\Actions\PruneDrafts;
use App\Modules\Expenses\Actions\ReadInvoice;
use App\Modules\Expenses\Actions\RejectRequest;
use App\Modules\Expenses\Actions\ReviewLine;
use App\Modules\Expenses\Actions\SendReimbursement;
use App\Modules\Expenses\Actions\UndoPayment;
use App\Modules\Expenses\Actions\UndoReceiptReview;
use App\Modules\Expenses\Actions\UpdateDraft;
use App\Modules\Expenses\Data\Decider;
use App\Modules\Expenses\Data\DraftChanges;
use App\Modules\Expenses\Data\DraftsToSend;
use App\Modules\Expenses\Data\LineDraft;
use App\Modules\Expenses\Enums\LineStatus;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\ExpenseCenter;
use App\Modules\Expenses\Models\ExpenseDraft;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpensePolicy;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function (): void {
    $this->logPath = storage_path('logs/expenses-privacy-'.getmypid().'.log');
    File::delete($this->logPath);
    config(['logging.default' => 'single', 'logging.channels.single.path' => $this->logPath, 'logging.channels.single.level' => 'debug']);
    Log::forgetChannel('single');
    Queue::fake();
});

afterEach(function (): void {
    File::delete($this->logPath);
});

it('logs no reason along asking for an advance', function (): void {
    $this->travelTo('2026-11-02 18:00:00');
    workIn($tenant = Tenant::factory()->create());
    $office = WorkCenter::factory()->for($tenant)->create();
    ExpenseCenter::factory()->create(['tenant_id' => $tenant->id, 'work_center_id' => $office->id]);
    $boss = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $ana = Employee::factory()->reportingTo($boss)->create(['work_center_id' => $office->id]);
    $category = ExpenseCategory::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Hospedaje']);
    $slug = asPerson($ana->id);

    $this->post(route('portal.expenses.requests.store', $slug), [
        'kind' => 'advance',
        'reason' => 'Consulta con mi oncólogo en Houston',
        'starts_on' => '2026-11-09',
        'ends_on' => '2026-11-11',
        'lines' => [['category_id' => $category->id, 'amount' => '3000']],
    ])->assertSessionHasNoErrors();

    $log = File::get($this->logPath);
    expect($log)->toContain('"expenses.request_submitted"')
        ->not->toContain('oncólogo')
        ->not->toContain('Houston');
});

it('logs no reason, no description and no file along asking for a reimbursement', function (): void {
    $this->travelTo('2026-11-02 18:00:00');
    Storage::fake(config()->string('filesystems.expense_files'));
    workIn($tenant = Tenant::factory()->create());
    $office = WorkCenter::factory()->for($tenant)->create();
    ExpenseCenter::factory()->create(['tenant_id' => $tenant->id, 'work_center_id' => $office->id]);
    $boss = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $ana = Employee::factory()->reportingTo($boss)->create(['work_center_id' => $office->id]);
    $category = ExpenseCategory::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Farmacia']);
    $slug = asPerson($ana->id);

    // Past the cap without invoice: why it went past is the person's words too.
    ExpensePolicy::factory()->create(['tenant_id' => $tenant->id, 'no_invoice_cap_cents' => 100_00]);

    $this->post(route('portal.expenses.requests.store', $slug), [
        'kind' => 'reimbursement',
        'reason' => 'Consulta con mi oncólogo en Houston',
        'starts_on' => '2026-10-28',
        'ends_on' => '2026-10-28',
        'lines' => [['category_id' => $category->id, 'amount' => '350', 'spent_on' => '2026-10-28', 'description' => 'Quimioterapia oral', 'overrun_reason' => 'La farmacia del hospital no factura']],
        'receipt_0' => new UploadedFile(__DIR__.'/../../Fixtures/photo.jpg', 'receta.jpg', null, null, true),
    ])->assertSessionHasNoErrors();

    $log = File::get($this->logPath);
    expect($log)->toContain('"expenses.request_submitted"')->toContain('"expenses.receipt_attached"')
        ->not->toContain('oncólogo')
        ->not->toContain('Quimioterapia')
        ->not->toContain('farmacia del hospital')
        ->not->toContain('receta')
        ->not->toContain('receipts/');
});

it('logs neither who issued an invoice nor its UUID: the issuer can be a person', function (): void {
    $this->travelTo('2026-11-02 18:00:00');
    Storage::fake(config()->string('filesystems.expense_files'));
    workIn($tenant = Tenant::factory()->create(['rfc' => 'XAXX010101000']));
    $office = WorkCenter::factory()->for($tenant)->create();
    ExpenseCenter::factory()->create(['tenant_id' => $tenant->id, 'work_center_id' => $office->id]);
    $boss = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $ana = Employee::factory()->reportingTo($boss)->create(['work_center_id' => $office->id]);
    $category = ExpenseCategory::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Hospedaje']);
    $slug = asPerson($ana->id);

    $this->post(route('portal.expenses.requests.store', $slug), [
        'kind' => 'reimbursement',
        'reason' => 'Visita a la planta de Monterrey',
        'starts_on' => '2026-10-28',
        'ends_on' => '2026-10-28',
        'lines' => [['category_id' => $category->id, 'amount' => '3000', 'spent_on' => '2026-10-28']],
        'invoice_0' => new UploadedFile(expenseInvoice(), 'factura.xml', 'text/xml', null, true),
    ])->assertSessionHasNoErrors();

    expect(File::get($this->logPath))->toContain('"expenses.receipt_attached"')
        ->not->toContain('AAA010101AAA')
        ->not->toContain('XAXX010101000')
        ->not->toContain('5f8e2a1c')
        ->not->toContain('5F8E2A1C');
});

it('logs no reason along a manager rejecting a request', function (): void {
    workIn($tenant = Tenant::factory()->create());
    $boss = Employee::factory()->create(['tenant_id' => $tenant->id]);
    $ana = Employee::factory()->reportingTo($boss)->create();
    $request = ExpenseRequest::factory()->create(['tenant_id' => $tenant->id, 'employee_id' => $ana->id, 'approver_employee_id' => $boss->id]);

    resolve(DecideAsManager::class)->handle($request->id, false, Decider::manager($boss->id), 'No pagamos consultas al oncólogo');

    expect(File::get($this->logPath))->toContain('"expenses.request_rejected"')->not->toContain('oncólogo');
});

it('logs no reason along accounting rejecting an advance', function (): void {
    workIn($tenant = Tenant::factory()->create());
    $request = ExpenseRequest::factory()->status(RequestStatus::AwaitingAccounting)->create(['tenant_id' => $tenant->id]);

    resolve(RejectRequest::class)->handle($request->id, Decider::accountant(accountantOf($tenant)->id), 'No pagamos consultas al oncólogo');

    expect(File::get($this->logPath))->toContain('"expenses.advance_rejected"')->not->toContain('oncólogo');
});

it('logs no reason along accounting rejecting a receipt', function (): void {
    workIn($tenant = Tenant::factory()->create());
    $request = ExpenseRequest::factory()->reimbursement()->status(RequestStatus::InReview)->create(['tenant_id' => $tenant->id]);
    $line = ExpenseLine::factory()->actual()->create(['tenant_id' => $tenant->id, 'request_id' => $request->id]);

    resolve(ReviewLine::class)->handle($line->id, false, Decider::accountant(accountantOf($tenant)->id), 'Es la receta del oncólogo');

    expect(File::get($this->logPath))->toContain('"expenses.receipt_reviewed"')->not->toContain('oncólogo');
});

it('logs no reason along accounting undoing a decision, only ids (C-29)', function (Closure $undo): void {
    $this->travelTo('2026-11-23 17:00:00');
    workIn($tenant = Tenant::factory()->create());
    $by = Decider::accountant(accountantOf($tenant)->id);

    $undo($tenant, $by);

    expect(File::get($this->logPath))->toContain('"expenses.decision_undone"')->not->toContain('oncólogo');
})->with([
    'a payment' => [function (Tenant $tenant, Decider $by): void {
        $request = ExpenseRequest::factory()->reimbursement()->status(RequestStatus::Settled)->create(['tenant_id' => $tenant->id]);
        resolve(UndoPayment::class)->handle($request->id, $by, 'Era la consulta del oncólogo');
    }],
    'the review of a receipt' => [function (Tenant $tenant, Decider $by): void {
        $request = ExpenseRequest::factory()->reimbursement()->status(RequestStatus::InReview)->create(['tenant_id' => $tenant->id]);
        $line = ExpenseLine::factory()->actual()->create(['tenant_id' => $tenant->id, 'request_id' => $request->id, 'status' => LineStatus::Accepted, 'reviewed_at' => now()]);
        resolve(UndoReceiptReview::class)->handle($line->id, $by, 'Era la receta del oncólogo');
    }],
]);

it('logs no description, no reason, no invoice and no file along the expenses a person keeps to ask for later', function (): void {
    draftsCompany();
    ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'no_invoice_cap_cents' => 100_00]);
    $advance = ExpenseRequest::factory()->status(RequestStatus::Released)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    $person = $this->ana->id;
    $kept = fn (string $id, LineDraft $draft): ExpenseDraft => resolve(CaptureExpense::class)->handle($id, $person, $draft);

    $sent = $kept((string) Str::uuid(), new LineDraft($this->taxi->id, 350_00, CarbonImmutable::parse('2026-11-10'), 'Quimioterapia oral', overrunReason: 'La farmacia del hospital no factura'));
    resolve(UpdateDraft::class)->handle($sent->id, $person, new DraftChanges(description: 'Consulta con mi oncólogo'));
    resolve(AttachDraftReceipt::class)->handle($sent->id, $person, null, null, draftsFixture('photo.jpg'));
    resolve(ReadInvoice::class)->handle(expenseInvoice(), $person);
    $moved = $kept((string) Str::uuid(), new LineDraft('', 10_403_20, CarbonImmutable::parse('2026-11-10'), xml: expenseInvoice()));
    resolve(MoveDraftToAdvance::class)->handle($moved->id, $person, $advance->id, overrunReason: 'Receta de Houston');
    resolve(SendReimbursement::class)->handle(new DraftsToSend($person, [$sent->id], 'Tratamiento en Houston'));
    resolve(DeleteDraft::class)->handle($kept((string) Str::uuid(), new LineDraft($this->taxi->id, 1_00, CarbonImmutable::parse('2026-11-10')))->id, $person);

    expect(File::get($this->logPath))
        ->toContain('"expenses.draft_captured"')->toContain('"expenses.draft_updated"')->toContain('"expenses.draft_receipt_attached"')
        ->toContain('"expenses.draft_moved"')->toContain('"expenses.request_submitted"')->toContain('"expenses.draft_deleted"')
        ->not->toContain('Quimioterapia')
        ->not->toContain('farmacia del hospital')
        ->not->toContain('oncólogo')
        ->not->toContain('Houston')
        ->not->toContain('HOTEL DE PRUEBA')
        ->not->toContain('AAA010101AAA')
        ->not->toContain('5f8e2a1c')
        ->not->toContain('receipts/');
});

it('logs no description, no amount, no name and no file along the nightly cleanup of what people keep to ask for later', function (): void {
    draftsCompany();
    $this->ana->forceFill(['name' => 'Ana Solís'])->save();
    $kept = fn (?string $photo): ExpenseDraft => resolve(CaptureExpense::class)->handle((string) Str::uuid(), $this->ana->id, new LineDraft($this->taxi->id, 4_321_00, CarbonImmutable::parse('2026-08-01'), 'Quimioterapia oral', photo: $photo));
    $warned = $kept(draftsFixture('photo.jpg'));
    $old = $kept(null);
    ExpenseDraft::query()->whereKey($warned->id)->toBase()->update(['touched_at' => '2026-08-01 18:00:00', 'prune_warned_at' => '2026-11-10 07:10:00']);
    ExpenseDraft::query()->whereKey($old->id)->toBase()->update(['touched_at' => '2026-08-01 18:00:00']);
    $beto = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->office->id, 'name' => 'Beto Ruiz', 'deactivated_at' => '2026-11-17 20:00:00', 'terminated_on' => '2026-11-17']);
    ExpenseDraft::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $beto->id, 'category_id' => $this->taxi->id, 'amount_cents' => 4_321_00, 'description' => 'Consulta con mi oncólogo']);
    $this->travelTo('2026-11-20 07:10:00');

    resolve(PruneDrafts::class)->handle();

    expect(File::get($this->logPath))
        ->toContain('"expenses.drafts_pruned"')->toContain('"expenses.drafts_prune_warned"')->toContain('"expenses.drafts_leave_noticed"')->toContain('"expenses.drafts_cleaned"')
        ->not->toContain('Quimioterapia')
        ->not->toContain('oncólogo')
        ->not->toContain('Ana Solís')
        ->not->toContain('Beto Ruiz')
        ->not->toContain('4321')
        ->not->toContain('receipts/');
});

it('logs only the end of the folio and what was found along accounting looking an invoice up: never the folio nor whose it is', function (): void {
    workIn($tenant = Tenant::factory()->create());
    $ana = Employee::factory()->create(['tenant_id' => $tenant->id, 'name' => 'Ana Ramos']);
    $request = ExpenseRequest::factory()->reimbursement()->status(RequestStatus::InReview)->create(['tenant_id' => $tenant->id, 'employee_id' => $ana->id]);
    ExpenseLine::factory()->invoiced('5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b')->create(['tenant_id' => $tenant->id, 'request_id' => $request->id]);
    ExpenseDraft::factory()->invoiced('6f0c6a40-1b7e-4b47-9a52-3d1e2f9a8c11')->create(['tenant_id' => $tenant->id, 'employee_id' => $ana->id]);
    $this->actingAs(accountantOf($tenant));

    foreach (['5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b', '6F0C6A40-1B7E-4B47-9A52-3D1E2F9A8C11'] as $folio) {
        $this->postJson(route('tenant.expenses.invoices.lookup', $tenant), ['folio' => $folio])->assertOk();
    }

    expect(File::get($this->logPath))
        ->toContain('"expenses.invoice_looked_up"')->toContain('"folio_ending":"5A6B","found":"request"')->toContain('"folio_ending":"8C11","found":"draft"')
        ->not->toContain('5F8E2A1C')->not->toContain('5f8e2a1c')
        ->not->toContain('6F0C6A40')->not->toContain('6f0c6a40')
        ->not->toContain('Ana Ramos')
        ->not->toContain($ana->id);
});
