<?php

declare(strict_types=1);

use App\Modules\Billing\Models\UsageCounter;
use App\Modules\Expenses\Actions\SubmitRequest;
use App\Modules\Expenses\Data\LineDraft;
use App\Modules\Expenses\Data\RequestDraft;
use App\Modules\Expenses\Enums\LinePhase;
use App\Modules\Expenses\Enums\LineStatus;
use App\Modules\Expenses\Enums\RequestKind;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Exceptions\RequestRefused;
use App\Modules\Expenses\Jobs\ExpenseToAccounting;
use App\Modules\Expenses\Jobs\ExpenseToApprove;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\ExpenseCenter;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpensePolicy;
use App\Modules\Expenses\Models\ExpensePolicyCap;
use App\Modules\Expenses\Models\ExpenseProject;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Models\ExpenseSetting;
use App\Modules\Expenses\Support\Pesos;
use App\Modules\Expenses\Support\ReceiptLock;
use App\Modules\Expenses\Support\RequestOpener;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

mutates(SubmitRequest::class);
mutates(Pesos::class);
mutates(RequestOpener::class);

beforeEach(function (): void {
    workIn($this->tenant = Tenant::factory()->create());
    // Monday 2 November 2026, noon in Mexico City.
    $this->travelTo('2026-11-02 18:00:00');
    Queue::fake();
    Storage::fake(config()->string('filesystems.expense_files'));
    $this->office = WorkCenter::factory()->for($this->tenant)->create();
    ExpenseCenter::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->office->id]);
    $this->boss = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->office->id]);
    $this->ana = Employee::factory()->reportingTo($this->boss)->create(['work_center_id' => $this->office->id]);
    $this->hotel = ExpenseCategory::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Hospedaje']);
    $this->meals = ExpenseCategory::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Alimentos']);
});

/**
 * An advance of Ana for a trip from Monday 9 to Wednesday 11 November: $3,000 of hotel and $1,200 of meals, unless told otherwise.
 *
 * @param  list<LineDraft>|null  $lines
 */
function expenseAdvanceOf(Employee $person, ?array $lines = null, ?string $projectId = null, RequestKind $kind = RequestKind::Advance): RequestDraft
{
    return new RequestDraft(
        $person->id,
        $kind,
        'Visita a la planta de Monterrey',
        $projectId,
        CarbonImmutable::parse('2026-11-09'),
        CarbonImmutable::parse('2026-11-11'),
        $lines ?? [new LineDraft(test()->hotel->id, 3_000_00), new LineDraft(test()->meals->id, 1_200_00)],
    );
}

/**
 * A reimbursement of Ana for what she spent on that trip: the hotel with the PDF of its bill and a taxi with the photo of
 * its ticket, unless told otherwise.
 *
 * @param  list<LineDraft>|null  $lines
 */
function expenseReimbursementOf(Employee $person, ?array $lines = null): RequestDraft
{
    $fixtures = __DIR__.'/../../Fixtures/';

    return expenseAdvanceOf($person, $lines ?? [
        new LineDraft(test()->hotel->id, 3_000_00, CarbonImmutable::parse('2026-10-28'), 'Dos noches', pdf: $fixtures.'policy.pdf'),
        new LineDraft(test()->meals->id, 350_00, CarbonImmutable::parse('2026-10-29'), photo: $fixtures.'photo.jpg'),
    ], kind: RequestKind::Reimbursement);
}

function submitExpense(RequestDraft $draft): ExpenseRequest
{
    return resolve(SubmitRequest::class)->handle($draft);
}

function expenseRefusalOf(Closure $submit): ?string
{
    try {
        $submit();
    } catch (RequestRefused $refused) {
        return $refused->reason;
    }

    return null;
}

it('asks for an advance: its manager has it, with the levels of the company frozen and an email queued for them', function (): void {
    $request = submitExpense(expenseAdvanceOf($this->ana));

    expect($request->only(['employee_id', 'reason', 'project_id', 'amount_cents', 'required_levels', 'current_level', 'approver_employee_id']))->toBe([
        'employee_id' => $this->ana->id,
        'reason' => 'Visita a la planta de Monterrey',
        'project_id' => null,
        'amount_cents' => 4_200_00,
        'required_levels' => 1,
        'current_level' => 1,
        'approver_employee_id' => $this->boss->id,
    ])
        ->and($request->kind)->toBe(RequestKind::Advance)
        ->and($request->status)->toBe(RequestStatus::AwaitingManager)
        ->and($request->starts_on->toDateString())->toBe('2026-11-09')
        ->and($request->ends_on->toDateString())->toBe('2026-11-11')
        ->and($request->step_started_on->toDateString())->toBe('2026-11-02');

    $lines = ExpenseLine::query()->where('request_id', $request->id)->orderByDesc('amount_cents')->get();
    expect($lines)->toHaveCount(2)
        ->and($lines->map(fn (ExpenseLine $line): array => [$line->category_id, $line->amount_cents, $line->phase, $line->status, $line->exceeds_policy, $line->deductible, $line->spent_on])->all())->toBe([
            [$this->hotel->id, 3_000_00, LinePhase::Estimate, LineStatus::Pending, false, false, null],
            [$this->meals->id, 1_200_00, LinePhase::Estimate, LineStatus::Pending, false, false, null],
        ]);

    Queue::assertPushed(ExpenseToApprove::class, fn (ExpenseToApprove $job): bool => $job->tenantId === $this->tenant->id && $job->requestId === $request->id && $job->managerId === $this->boss->id);
});

it('names a project of the company', function (): void {
    $project = ExpenseProject::factory()->create(['tenant_id' => $this->tenant->id]);

    expect(submitExpense(expenseAdvanceOf($this->ana, projectId: $project->id))->project_id)->toBe($project->id);
});

it('adds the level of the threshold only above it', function (int $first, int $levels): void {
    ExpenseSetting::factory()->create(['tenant_id' => $this->tenant->id, 'approval_levels' => 2, 'threshold_cents' => 4_200_00]);

    expect(submitExpense(expenseAdvanceOf($this->ana, [new LineDraft($this->hotel->id, $first), new LineDraft($this->meals->id, 1_200_00)]))->required_levels)->toBe($levels);
})->with([
    'the total equal to the threshold' => [3_000_00, 2],
    'one cent above it' => [3_000_01, 3],
]);

it('goes straight to accounting when nobody of the chain can approve it: accounting is told, no manager', function (): void {
    $accountant = memberOf($this->tenant, TenantRole::Accounting);
    $alone = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->office->id]);

    $request = submitExpense(expenseAdvanceOf($alone));

    expect($request->status)->toBe(RequestStatus::AwaitingAccounting)
        ->and($request->approver_employee_id)->toBeNull()
        ->and($request->required_levels)->toBe(1);
    Queue::assertNotPushed(ExpenseToApprove::class);
    Queue::assertPushed(ExpenseToAccounting::class, fn (ExpenseToAccounting $job): bool => $job->requestId === $request->id && $job->userId === $accountant->id && $job->status === RequestStatus::AwaitingAccounting);
});

it('sends a reimbursement nobody of the chain can approve straight to the review of its receipts, never to be released', function (): void {
    memberOf($this->tenant, TenantRole::Accounting);
    $alone = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->office->id]);

    expect(submitExpense(expenseReimbursementOf($alone))->status)->toBe(RequestStatus::InReview);
    Queue::assertPushed(ExpenseToAccounting::class, fn (ExpenseToAccounting $job): bool => $job->status === RequestStatus::InReview);
});

it('skips a manager who left and asks the next one up', function (): void {
    $director = Employee::factory()->create(['tenant_id' => $this->tenant->id]);
    $gone = Employee::factory()->reportingTo($director)->deactivated()->create();
    $carlos = Employee::factory()->reportingTo($gone)->create(['work_center_id' => $this->office->id]);

    expect(submitExpense(expenseAdvanceOf($carlos))->approver_employee_id)->toBe($director->id);
});

it('starts the step on the day of Mexico City, not of UTC', function (): void {
    // 05:00 UTC of Tuesday is still Monday 23:00 in Mexico City.
    $this->travelTo('2026-11-03 05:00:00');

    expect(submitExpense(expenseAdvanceOf($this->ana))->step_started_on->toDateString())->toBe('2026-11-02');
});

it('marks a line above the cap of its category, never at it, and does not stop the request', function (int $amount, bool $exceeds): void {
    $policy = ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id]);
    ExpensePolicyCap::factory()->create(['tenant_id' => $this->tenant->id, 'policy_id' => $policy->id, 'category_id' => $this->hotel->id, 'max_cents' => 2_500_00]);

    $request = submitExpense(expenseAdvanceOf($this->ana, [new LineDraft($this->hotel->id, $amount, overrunReason: 'Es temporada alta.'), new LineDraft($this->meals->id, 1_200_00)]));
    $hotel = ExpenseLine::query()->where('request_id', $request->id)->where('category_id', $this->hotel->id)->sole();

    // Why it goes past is kept only when it does.
    expect([$hotel->exceeds_policy, $hotel->overrun_reason])->toBe([$exceeds, $exceeds ? 'Es temporada alta.' : null])
        ->and(ExpenseLine::query()->where('request_id', $request->id)->where('category_id', $this->meals->id)->sole()->exceeds_policy)->toBeFalse();
})->with([
    'at the cap' => [2_500_00, false],
    'one cent above' => [2_500_01, true],
]);

it('refuses a person whose work center does not have Gastos on, and writes nothing', function (): void {
    $plant = WorkCenter::factory()->for($this->tenant)->create();
    $carlos = Employee::factory()->reportingTo($this->boss)->create(['work_center_id' => $plant->id]);

    expect(expenseRefusalOf(fn () => submitExpense(expenseAdvanceOf($carlos))))->toBe('center_disabled')
        ->and(ExpenseRequest::query()->count())->toBe(0)
        ->and(ExpenseLine::query()->count())->toBe(0);
    Queue::assertNothingPushed();
});

it('refuses a person of another company as if their center had Gastos off', function (): void {
    $other = Employee::factory()->create();

    expect(expenseRefusalOf(fn () => submitExpense(expenseAdvanceOf($other))))->toBe('center_disabled');
});

it('refuses a second advance while one is open only when the company blocks it', function (string $status, bool $blocks, ?string $refusal): void {
    ExpenseSetting::factory()->create(['tenant_id' => $this->tenant->id, 'block_open_advances' => $blocks]);
    ExpenseRequest::factory()->status(RequestStatus::from($status))->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);

    expect(expenseRefusalOf(fn () => submitExpense(expenseAdvanceOf($this->ana))))->toBe($refusal)
        ->and(ExpenseRequest::query()->count())->toBe($refusal === null ? 2 : 1);
})->with([
    'released, blocked' => ['released', true, 'open_advance'],
    'in review, blocked' => ['in_review', true, 'open_advance'],
    'waiting for its return, blocked' => ['approved', true, 'open_advance'],
    'released, not blocked' => ['released', false, null],
    'waiting for its return, not blocked' => ['approved', false, null],
    // Settled once accounting confirmed the return: resolved.
    'settled, blocked' => ['settled', true, null],
    // Asked and not answered yet is open too (final ruling #7): «anticipos abiertos que no están resueltos».
    'waiting for its manager, blocked' => ['awaiting_manager', true, 'open_advance'],
    'waiting for accounting, blocked' => ['awaiting_accounting', true, 'open_advance'],
    'waiting for its manager, not blocked' => ['awaiting_manager', false, null],
    'rejected, blocked' => ['rejected', true, null],
    'cancelled, blocked' => ['cancelled', true, null],
]);

it('lets a reimbursement in review or approved, or another person\'s advance, not block an advance', function (): void {
    ExpenseSetting::factory()->create(['tenant_id' => $this->tenant->id, 'block_open_advances' => true]);
    ExpenseRequest::factory()->reimbursement()->status(RequestStatus::InReview)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    ExpenseRequest::factory()->reimbursement()->status(RequestStatus::Approved)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    ExpenseRequest::factory()->status(RequestStatus::Released)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->boss->id]);

    expect(expenseRefusalOf(fn () => submitExpense(expenseAdvanceOf($this->ana))))->toBeNull();
});

it('refuses a reimbursement without its receipts', function (): void {
    expect(expenseRefusalOf(fn () => submitExpense(expenseAdvanceOf($this->ana, kind: RequestKind::Reimbursement))))->toBe('receipt_missing')
        ->and(ExpenseRequest::query()->count())->toBe(0);
});

it('asks for a reimbursement with what was spent and its receipts, not deductible without an invoice, through the same chain', function (): void {
    $request = submitExpense(expenseReimbursementOf($this->ana));

    expect($request->kind)->toBe(RequestKind::Reimbursement)
        ->and($request->status)->toBe(RequestStatus::AwaitingManager)
        ->and($request->approver_employee_id)->toBe($this->boss->id)
        ->and($request->amount_cents)->toBe(3_350_00);

    $lines = ExpenseLine::query()->where('request_id', $request->id)->orderByDesc('amount_cents')->get();
    expect($lines->map(fn (ExpenseLine $line): array => [$line->phase, $line->status, $line->spent_on?->toDateString(), $line->description, $line->deductible, $line->pdf_path !== null, $line->photo_path !== null])->all())->toBe([
        [LinePhase::Actual, LineStatus::Pending, '2026-10-28', 'Dos noches', false, true, false],
        [LinePhase::Actual, LineStatus::Pending, '2026-10-29', null, false, false, true],
    ])
        ->and(Storage::disk(config()->string('filesystems.expense_files'))->allFiles())->toEqualCanonicalizing([$lines[0]->pdf_path, $lines[1]->photo_path]);
    Queue::assertPushed(ExpenseToApprove::class, fn (ExpenseToApprove $job): bool => $job->requestId === $request->id);
});

it('refuses a reimbursement with a line without its receipt or without its day, and keeps no file', function (Closure $lines, string $refusal): void {
    expect(expenseRefusalOf(fn () => submitExpense(expenseReimbursementOf($this->ana, $lines()))))->toBe($refusal)
        ->and(ExpenseRequest::query()->count())->toBe(0)
        ->and(Storage::disk(config()->string('filesystems.expense_files'))->allFiles())->toBe([]);
})->with([
    'one line without receipt' => [fn () => [
        new LineDraft(test()->hotel->id, 3_000_00, CarbonImmutable::parse('2026-10-28'), photo: __DIR__.'/../../Fixtures/photo.jpg'),
        new LineDraft(test()->meals->id, 350_00, CarbonImmutable::parse('2026-10-29')),
    ], 'receipt_missing'],
    'one line without its day' => [fn () => [new LineDraft(test()->meals->id, 350_00, photo: __DIR__.'/../../Fixtures/photo.jpg')], 'spent_on_missing'],
]);

it('marks a reimbursement line without invoice above the no-invoice cap, and still sends it', function (): void {
    ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'no_invoice_cap_cents' => 300_00]);

    $fixtures = __DIR__.'/../../Fixtures/';
    $request = submitExpense(expenseReimbursementOf($this->ana, [
        new LineDraft($this->hotel->id, 3_000_00, CarbonImmutable::parse('2026-10-28'), 'Dos noches', pdf: $fixtures.'policy.pdf', overrunReason: 'El hotel no factura.'),
        new LineDraft($this->meals->id, 350_00, CarbonImmutable::parse('2026-10-29'), photo: $fixtures.'photo.jpg', overrunReason: 'Cena con el equipo.'),
    ]));

    expect(ExpenseLine::query()->where('request_id', $request->id)->orderBy('amount_cents')->pluck('exceeds_policy')->all())->toBe([true, true])
        ->and($request->status)->toBe(RequestStatus::AwaitingManager);
});

// Past the policy, never without why (C-17): an estimate over its category's cap, and the line without invoice that takes
// a reimbursement past its cap per request, each said of its own line; nothing is kept.
it('refuses a line past the policy without why, on its line', function (Closure $draft, int $index): void {
    $policy = ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'no_invoice_request_cap_cents' => 3_200_00]);
    ExpensePolicyCap::factory()->create(['tenant_id' => $this->tenant->id, 'policy_id' => $policy->id, 'category_id' => $this->meals->id, 'max_cents' => 1_000_00]);

    expect(expenseRefusedLine(fn () => submitExpense($draft())))->toBe(['overrun_reason_missing', $index, null])
        ->and(ExpenseRequest::query()->count())->toBe(0)
        ->and(Storage::disk(config()->string('filesystems.expense_files'))->allFiles())->toBe([]);
})->with([
    'an estimate over its cap' => [fn () => expenseAdvanceOf(test()->ana), 1],
    'a reimbursement over its cap without invoice per request' => [fn () => expenseReimbursementOf(test()->ana, [
        new LineDraft(test()->hotel->id, 3_000_00, CarbonImmutable::parse('2026-10-28'), pdf: __DIR__.'/../../Fixtures/policy.pdf'),
        new LineDraft(test()->hotel->id, 350_00, CarbonImmutable::parse('2026-10-29'), photo: __DIR__.'/../../Fixtures/photo.jpg', overrunReason: '   '),
    ]), 1],
]);

it('does not hold a reimbursement for an open advance, even with the block on', function (): void {
    ExpenseSetting::factory()->create(['tenant_id' => $this->tenant->id, 'block_open_advances' => true]);
    ExpenseRequest::factory()->status(RequestStatus::Released)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);

    expect(submitExpense(expenseReimbursementOf($this->ana))->kind)->toBe(RequestKind::Reimbursement);
});

it('says which line has the invoice it cannot read, to take its category from', function (): void {
    $lines = [
        new LineDraft($this->hotel->id, 3_000_00, CarbonImmutable::parse('2026-10-28'), pdf: __DIR__.'/../../Fixtures/policy.pdf'),
        new LineDraft('', 350_00, CarbonImmutable::parse('2026-10-29'), xml: sys_get_temp_dir().'/gone-invoice.xml'),
    ];

    try {
        submitExpense(expenseReimbursementOf($this->ana, $lines));
        $refused = null;
    } catch (RequestRefused $refusal) {
        $refused = $refusal;
    }

    expect($refused?->reason)->toBe('receipt_unreadable')
        ->and($refused?->lineIndex)->toBe(1)
        ->and(ExpenseRequest::query()->count())->toBe(0);
});

it('says which line has the receipt it cannot keep, and keeps none of the files of the others', function (string $photo): void {
    $lines = [
        new LineDraft($this->hotel->id, 3_000_00, CarbonImmutable::parse('2026-10-28'), pdf: __DIR__.'/../../Fixtures/policy.pdf'),
        new LineDraft($this->meals->id, 350_00, CarbonImmutable::parse('2026-10-29'), photo: $photo),
    ];

    try {
        submitExpense(expenseReimbursementOf($this->ana, $lines));
        $refused = null;
    } catch (RequestRefused $refusal) {
        $refused = $refusal;
    }

    expect($refused?->reason)->toBe('receipt_unreadable')
        ->and($refused?->lineIndex)->toBe(1)
        ->and(ExpenseRequest::query()->count())->toBe(0)
        ->and(Storage::disk(config()->string('filesystems.expense_files'))->allFiles())->toBe([]);
})->with([
    'a PDF sent as a photo' => [__DIR__.'/../../Fixtures/policy.pdf'],
    'an upload that is gone' => [__DIR__.'/../../Fixtures/gone.jpg'],
]);

it('leaves no file and no storage taken when the request cannot be saved after its receipts went in', function (): void {
    [, $account] = paidCompany();
    planFor($account, [], $this->tenant);
    config(['billing.versions.v2.plans.cumplimiento.quotas.storage_bytes' => 100_000_000]);
    ExpenseLine::created(fn (ExpenseLine $line) => $line->amount_cents === 350_00 ? throw new RuntimeException('database down') : null);

    expect(fn () => submitExpense(expenseReimbursementOf($this->ana)))->toThrow(RuntimeException::class, 'database down')
        ->and(ExpenseRequest::query()->count())->toBe(0)
        ->and(Storage::disk(config()->string('filesystems.expense_files'))->allFiles())->toBe([])
        ->and((int) UsageCounter::query()->where('tenant_id', $this->tenant->id)->where('meter', 'storage_bytes')->sum('used'))->toBe(0);
});

/** How SubmitRequest refused, with the line it says. */
function expenseRefusedLine(Closure $submit): ?array
{
    try {
        $submit();
    } catch (RequestRefused $refused) {
        return [$refused->reason, $refused->lineIndex, $refused->getPrevious()?->getMessage()];
    }

    return null;
}

it('asks for a reimbursement with invoices: deductible, and the category the SAT key says when the person left it empty', function (): void {
    $this->tenant->forceFill(['rfc' => 'XAXX010101000'])->save();
    $this->hotel->forceFill(['sat_prefixes' => ['9011']])->save();
    $this->meals->forceFill(['sat_prefixes' => ['9010']])->save();
    $lodging = ExpenseCategory::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Hotel de viaje', 'sat_prefixes' => ['901118']]);
    ExpenseCategory::factory()->archived()->create(['tenant_id' => $this->tenant->id, 'sat_prefixes' => ['90111800']]);

    $request = submitExpense(expenseReimbursementOf($this->ana, [
        new LineDraft('', 3_000_00, CarbonImmutable::parse('2026-10-28'), xml: expenseInvoice()),
        new LineDraft($this->meals->id, 350_00, CarbonImmutable::parse('2026-10-29'), xml: expenseInvoice(['5f8e2a1c' => '6f8e2a1c'])),
    ]));

    $lines = ExpenseLine::query()->where('request_id', $request->id)->orderByDesc('amount_cents')->get();
    expect($lines->map(fn (ExpenseLine $line): array => [$line->category_id, $line->deductible, $line->sat_status])->all())->toBe([
        [$lodging->id, true, null], // the SAT is switched off in the tests: never asked
        [$this->meals->id, true, null],
    ])
        ->and(Storage::disk(config()->string('filesystems.expense_files'))->allFiles())->toEqualCanonicalizing($lines->pluck('xml_path')->all());
});

it('asks for the category of a line whose invoice names none of the company, or that has no invoice', function (Closure $xml): void {
    $this->tenant->forceFill(['rfc' => 'XAXX010101000'])->save();

    expect(expenseRefusedLine(fn () => submitExpense(expenseReimbursementOf($this->ana, [
        new LineDraft($this->meals->id, 350_00, CarbonImmutable::parse('2026-10-29'), photo: __DIR__.'/../../Fixtures/photo.jpg'),
        new LineDraft('', 3_000_00, CarbonImmutable::parse('2026-10-28'), pdf: __DIR__.'/../../Fixtures/policy.pdf', xml: $xml()),
    ]))))->toBe(['category_missing', 1, null])
        ->and(ExpenseRequest::query()->count())->toBe(0);
})->with([
    'an invoice of other keys' => [fn (): string => expenseInvoice()],
    'no invoice' => [fn (): ?string => null],
]);

it('says which line has an XML that is not an invoice, in its own words', function (): void {
    $this->tenant->forceFill(['rfc' => 'XAXX010101000'])->save();

    expect(expenseRefusedLine(fn () => submitExpense(expenseReimbursementOf($this->ana, [
        new LineDraft($this->hotel->id, 3_000_00, CarbonImmutable::parse('2026-10-28'), xml: expenseInvoice()),
        new LineDraft($this->meals->id, 350_00, CarbonImmutable::parse('2026-10-29'), xml: expenseInvoice(['Moneda="MXN"' => 'Moneda="USD"'])),
    ]))))->toBe(['invoice_unreadable', 1, 'La factura debe estar en pesos (MXN).'])
        ->and(Storage::disk(config()->string('filesystems.expense_files'))->allFiles())->toBe([]);
});

it('refuses the same invoice on two lines of a request, and keeps none of the files', function (): void {
    $this->tenant->forceFill(['rfc' => 'XAXX010101000'])->save();

    expect(expenseRefusedLine(fn () => submitExpense(expenseReimbursementOf($this->ana, [
        new LineDraft($this->hotel->id, 3_000_00, CarbonImmutable::parse('2026-10-28'), xml: expenseInvoice()),
        new LineDraft($this->meals->id, 350_00, CarbonImmutable::parse('2026-10-29'), xml: expenseInvoice()),
    ]))))->toBe(['invoice_used', 1, null])
        ->and(ExpenseRequest::query()->count())->toBe(0)
        ->and(Storage::disk(config()->string('filesystems.expense_files'))->allFiles())->toBe([]);
});

it('refuses a day of the expense after today in Mexico City, even when it is already that day in UTC', function (string $spentOn, ?array $refusal): void {
    // Tuesday 3 November at 05:00 UTC is still Monday 2 November in Mexico City.
    $this->travelTo('2026-11-03 05:00:00');

    expect(expenseRefusedLine(fn () => submitExpense(expenseReimbursementOf($this->ana, [
        new LineDraft($this->meals->id, 350_00, CarbonImmutable::parse('2026-10-29'), photo: __DIR__.'/../../Fixtures/photo.jpg'),
        new LineDraft($this->hotel->id, 3_000_00, CarbonImmutable::parse($spentOn), pdf: __DIR__.'/../../Fixtures/policy.pdf'),
    ]))))->toBe($refusal);
})->with([
    'today' => ['2026-11-02', null],
    'tomorrow' => ['2026-11-03', ['spent_on_future', 1, null]],
]);

it('refuses a request with no lines or with a line of zero or less', function (array $amounts, string $refusal): void {
    $lines = array_map(fn (int $amount): LineDraft => new LineDraft($this->hotel->id, $amount), $amounts);

    expect(expenseRefusalOf(fn () => submitExpense(expenseAdvanceOf($this->ana, $lines))))->toBe($refusal)
        ->and(ExpenseRequest::query()->count())->toBe(0);
})->with([
    'no lines' => [[], 'no_lines'],
    'a line of zero' => [[1_000_00, 0], 'amount_not_positive'],
    'a negative line' => [[-1], 'amount_not_positive'],
]);

it('refuses a category or a project archived or of another company', function (Closure $draft, string $refusal): void {
    expect(expenseRefusalOf(fn () => submitExpense($draft())))->toBe($refusal)
        ->and(ExpenseRequest::query()->count())->toBe(0);
})->with([
    'an archived category' => [fn () => expenseAdvanceOf(test()->ana, [new LineDraft(ExpenseCategory::factory()->archived()->create(['tenant_id' => test()->tenant->id])->id, 100_00)]), 'category_unavailable'],
    'a category of another company' => [fn () => expenseAdvanceOf(test()->ana, [new LineDraft(ExpenseCategory::factory()->create()->id, 100_00)]), 'category_unavailable'],
    'an archived project' => [fn () => expenseAdvanceOf(test()->ana, projectId: ExpenseProject::factory()->create(['tenant_id' => test()->tenant->id, 'archived_at' => now()])->id), 'project_unavailable'],
    'a project of another company' => [fn () => expenseAdvanceOf(test()->ana, projectId: ExpenseProject::factory()->create()->id), 'project_unavailable'],
]);

it('keeps a line of zero out of the database too', function (): void {
    $request = ExpenseRequest::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);

    expect(fn () => ExpenseLine::factory()->create(['tenant_id' => $this->tenant->id, 'request_id' => $request->id, 'category_id' => $this->hotel->id, 'amount_cents' => 0]))->toThrow(QueryException::class);
});

it('takes the locks of every receipt of a reimbursement in the order of their keys, before the first line, whatever order the lines came in', function (): void {
    $this->tenant->forceFill(['rfc' => 'XAXX010101000'])->save();
    $photo = __DIR__.'/../../Fixtures/photo.jpg';
    DB::enableQueryLog();

    // Two requests with the same receipts in another order take them in the same one: neither waits for the other in a circle.
    submitExpense(expenseReimbursementOf($this->ana, [
        new LineDraft($this->hotel->id, 3_000_00, CarbonImmutable::parse('2026-10-28'), xml: expenseInvoice(['5f8e2a1c' => '6f8e2a1c'])),
        new LineDraft($this->meals->id, 350_00, CarbonImmutable::parse('2026-10-29'), photo: $photo),
        new LineDraft($this->meals->id, 120_00, CarbonImmutable::parse('2026-10-29'), xml: expenseInvoice()),
    ]));

    $locked = collect(DB::getQueryLog())->where('query', ReceiptLock::TAKE)->map(fn (array $query): mixed => $query['bindings'][0])->values();
    $keys = ReceiptLock::keysInOrder($this->tenant->id, ['6f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b', hash_file('sha256', $photo) ?: '', '5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b']);
    expect($keys)->toHaveCount(3)
        ->and($locked->take(3)->all())->toBe($keys);
});
