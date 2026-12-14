<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Expenses\Actions\AddProofLine;
use App\Modules\Expenses\Actions\AttachReceipt;
use App\Modules\Expenses\Actions\ConfirmReturn;
use App\Modules\Expenses\Actions\DeclareNothingSpent;
use App\Modules\Expenses\Actions\MarkPaid;
use App\Modules\Expenses\Actions\RemoveLine;
use App\Modules\Expenses\Actions\ReviewLine;
use App\Modules\Expenses\Actions\SubmitProof;
use App\Modules\Expenses\Data\Decider;
use App\Modules\Expenses\Data\LineDraft;
use App\Modules\Expenses\Enums\LinePhase;
use App\Modules\Expenses\Enums\LineStatus;
use App\Modules\Expenses\Enums\PaidWith;
use App\Modules\Expenses\Enums\RequestKind;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Enums\SettledBy;
use App\Modules\Expenses\Exceptions\AlreadyDecided;
use App\Modules\Expenses\Exceptions\DraftsRefused;
use App\Modules\Expenses\Exceptions\RequestRefused;
use App\Modules\Expenses\Jobs\ExpenseDecided;
use App\Modules\Expenses\Jobs\ExpenseReceiptRejected;
use App\Modules\Expenses\Jobs\ExpenseToAccounting;
use App\Modules\Expenses\Jobs\ExpenseToApprove;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Models\ExpenseSetting;
use App\Modules\Expenses\Support\ProofClosing;
use App\Modules\Expenses\Support\Settlement;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

mutates(ReviewLine::class, RemoveLine::class, AddProofLine::class, SubmitProof::class, DeclareNothingSpent::class, MarkPaid::class, ConfirmReturn::class);
mutates(ProofClosing::class);
mutates(Settlement::class);

// Accounting reviews what was spent receipt by receipt (diseño §5.4, decided by Victor): a rejected one goes back to the
// person, who replaces it or takes it out, and the request stays alive. Once every receipt is accepted, a reimbursement is
// approved, to be paid.

beforeEach(function (): void {
    workIn($this->tenant = Tenant::factory()->create());
    $this->travelTo('2026-11-20 18:00:00');
    Queue::fake();
    config(['filesystems.expense_files' => 'fake-expense_files']);
    Storage::fake('fake-expense_files');
    $this->ana = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Ana Solís', 'email' => 'ana@acme.test']);
    $this->carla = accountantOf($this->tenant);
    $this->owner = inRoster(ownerOf($this->tenant), $this->tenant);
    $this->hotel = ExpenseCategory::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Hospedaje']);
    $this->taxi = ExpenseCategory::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Transporte']);
});

/** A reimbursement of Ana in review: a hotel of $3,000 and a taxi of $350, each with its photo. */
function inReview(): ExpenseRequest
{
    $request = ExpenseRequest::factory()->reimbursement()->status(RequestStatus::InReview)->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id, 'amount_cents' => 3_350_00]);
    spent($request, test()->hotel, 3_000_00);
    spent($request, test()->taxi, 350_00);

    return $request;
}

/** What was spent, with its photo on the disk. */
function spent(ExpenseRequest $request, ExpenseCategory $category, int $cents, LineStatus $status = LineStatus::Pending): ExpenseLine
{
    $photo = "receipts/{$request->tenant_id}/".Str::uuid().'.jpg';
    Storage::disk('fake-expense_files')->put($photo, 'foto');

    return ExpenseLine::factory()->actual()->create([
        'tenant_id' => $request->tenant_id, 'request_id' => $request->id, 'category_id' => $category->id, 'amount_cents' => $cents, 'photo_path' => $photo, 'status' => $status,
        'rejection_reason' => $status === LineStatus::Rejected ? 'La foto no se lee.' : null,
    ]);
}

function lineOf(ExpenseRequest $request, ExpenseCategory $category): ExpenseLine
{
    return ExpenseLine::query()->where('request_id', $request->id)->where('category_id', $category->id)->sole();
}

function reviewLine(ExpenseLine $line, bool $accept, ?Decider $by = null, ?string $reason = 'La factura es de otra fecha.'): ExpenseLine
{
    return resolve(ReviewLine::class)->handle($line->id, $accept, $by ?? Decider::accountant(test()->carla->id), $accept ? null : $reason);
}

it('accepts a receipt, and the request waits for the rest', function (): void {
    $request = inReview();

    $line = reviewLine(lineOf($request, $this->taxi), true);

    expect($line->fresh()?->status)->toBe(LineStatus::Accepted)
        ->and($request->refresh()->status)->toBe(RequestStatus::InReview);
    $entry = AuditEntry::query()->sole();
    expect($entry->only(['event', 'subject_id']))->toBe(['event' => 'expenses.receipt_accepted', 'subject_id' => $request->id])
        ->and($entry->metadata)->toEqual(['employee_id' => $this->ana->id, 'line_id' => $line->id, 'amount_cents' => 350_00]);
});

it('rejects a receipt with its reason, tells the person, and the request stays alive', function (): void {
    $request = inReview();

    $line = reviewLine(lineOf($request, $this->hotel), false, reason: '  La factura es de otra fecha.  ')->fresh();

    expect($line?->only(['status', 'rejection_reason']))->toBe(['status' => LineStatus::Rejected, 'rejection_reason' => 'La factura es de otra fecha.'])
        ->and($request->refresh()->status)->toBe(RequestStatus::InReview);
    Queue::assertPushed(ExpenseReceiptRejected::class, fn (ExpenseReceiptRejected $job): bool => $job->tenantId === $this->tenant->id && $job->lineId === $line?->id);
    $entry = AuditEntry::query()->sole();
    expect($entry->event)->toBe('expenses.receipt_rejected')->and(json_encode($entry->metadata))->not->toContain('fecha');
});

// From when accounting may undo it (C-29): the moment it decided, whatever it decided.
it('keeps when a receipt was reviewed, accepted or rejected', function (bool $accept): void {
    $line = lineOf(inReview(), $this->hotel);

    expect($line->reviewed_at)->toBeNull()
        ->and(reviewLine($line, $accept)->fresh()?->reviewed_at?->toIso8601String())->toBe(now()->toIso8601String());
})->with(['accepted' => [true], 'rejected' => [false]]);

it('asks for the reason of a rejected receipt, 5 to 500 characters', function (?string $reason): void {
    $line = lineOf(inReview(), $this->hotel);

    expect(fn () => reviewLine($line, false, reason: $reason))->toThrow(ValidationException::class);
    expect($line->fresh()?->status)->toBe(LineStatus::Pending);
})->with(['none' => [null], 'four characters' => ['Nop.'], '501 characters' => [str_repeat('a', 501)]]);

it('approves a reimbursement once every receipt is accepted, and tells the person', function (): void {
    $request = inReview();
    reviewLine(lineOf($request, $this->hotel), true);
    Queue::assertNotPushed(ExpenseDecided::class);

    reviewLine(lineOf($request, $this->taxi), true);

    expect($request->refresh()->status)->toBe(RequestStatus::Approved);
    Queue::assertPushed(ExpenseDecided::class, fn (ExpenseDecided $job): bool => $job->requestId === $request->id && $job->status === RequestStatus::Approved);
});

it('keeps a reimbursement in review while a receipt is rejected', function (): void {
    $request = inReview();
    reviewLine(lineOf($request, $this->hotel), false);

    reviewLine(lineOf($request, $this->taxi), true);

    expect($request->refresh()->status)->toBe(RequestStatus::InReview);
});

it('lets one accountant review a receipt: the second one is told it was answered', function (): void {
    $request = inReview();
    reviewLine(lineOf($request, $this->hotel), true);
    $other = Decider::accountant(accountantOf($this->tenant)->id);

    reviewLine(lineOf($request, $this->taxi), true);

    // Both accepting the last receipt at once: the second waits for the first, and finds it answered.
    expect(fn () => reviewLine(lineOf($request, $this->taxi), true, $other))->toThrow(AlreadyDecided::class)
        ->and(fn () => reviewLine(lineOf($request, $this->taxi), false, $other))->toThrow(AlreadyDecided::class);
    expect($request->refresh()->status)->toBe(RequestStatus::Approved)
        ->and(AuditEntry::query()->count())->toBe(2);
    Queue::assertPushed(ExpenseDecided::class, 1);
});

it('reviews no receipt of a request that is not in review', function (RequestStatus $status): void {
    $request = inReview();
    $request->forceFill(['status' => $status, 'cancelled_at' => now(), 'settled_at' => now()])->save();

    expect(fn () => reviewLine(lineOf($request, $this->taxi), true))->toThrow(AlreadyDecided::class);
})->with([RequestStatus::Approved, RequestStatus::Cancelled, RequestStatus::Settled]);

it('never lets an accountant review the receipts of what they asked for themself', function (): void {
    $this->carla->forceFill(['email' => 'Ana@Acme.test'])->save();
    $line = lineOf(inReview(), $this->taxi);

    expect(fn () => reviewLine($line, true))->toThrow(AuthorizationException::class);
    expect($line->fresh()?->status)->toBe(LineStatus::Pending);
});

it('keeps the owner reviewing in place of accounting in the audit trail, never with the reason', function (): void {
    $line = lineOf(inReview(), $this->hotel);

    reviewLine($line, false, Decider::owner($this->owner->id), 'Gasto personal, no de la empresa');

    $entry = AuditEntry::query()->sole();
    expect($entry->event)->toBe('expenses.decided_by_owner')
        ->and($entry->metadata)->toEqual(['employee_id' => $this->ana->id, 'line_id' => $line->id, 'amount_cents' => 3_000_00, 'accepted' => false])
        ->and(json_encode($entry->metadata))->not->toContain('personal');
});

it('reviews no receipt of another company, nor an estimate', function (): void {
    $other = ExpenseLine::factory()->actual()->create();
    $request = inReview();
    $estimate = ExpenseLine::factory()->create(['tenant_id' => $this->tenant->id, 'request_id' => $request->id, 'category_id' => $this->taxi->id]);

    expect(fn () => reviewLine($other, true))->toThrow(ModelNotFoundException::class)
        ->and(fn () => reviewLine($estimate, true))->toThrow(ModelNotFoundException::class);
});

function removeLine(ExpenseLine $line, ?string $employeeId = null): void
{
    resolve(RemoveLine::class)->handle($line->id, $employeeId ?? test()->ana->id);
}

function lineRefusal(Closure $act): ?string
{
    try {
        $act();
    } catch (RequestRefused $refused) {
        return $refused->reason;
    }

    return null;
}

it('takes out a rejected receipt, with its files and the amount it asked for: what is left is approved', function (): void {
    $request = inReview();
    $hotel = reviewLine(lineOf($request, $this->hotel), false);
    reviewLine(lineOf($request, $this->taxi), true);

    removeLine($hotel);

    expect(ExpenseLine::query()->whereKey($hotel->id)->exists())->toBeFalse()
        ->and(Storage::disk('fake-expense_files')->exists($hotel->photo_path ?? ''))->toBeFalse()
        ->and($request->refresh()->only(['status', 'amount_cents']))->toBe(['status' => RequestStatus::Approved, 'amount_cents' => 350_00]);
    Queue::assertPushed(ExpenseDecided::class, fn (ExpenseDecided $job): bool => $job->status === RequestStatus::Approved);
});

it('takes out no receipt accounting has not rejected, nor the last one of a request in review', function (): void {
    $request = inReview();
    $hotel = reviewLine(lineOf($request, $this->hotel), false);
    $taxi = lineOf($request, $this->taxi);

    expect(lineRefusal(fn () => removeLine($taxi)))->toBe('line_closed');

    removeLine(reviewLine($taxi, false));

    expect(lineRefusal(fn () => removeLine($hotel)))->toBe('last_line')
        ->and(ExpenseLine::query()->whereKey($hotel->id)->exists())->toBeTrue();
});

it('takes out no line of someone else, nor of another company', function (Closure $line): void {
    inReview();

    expect(fn () => removeLine($line()))->toThrow(ModelNotFoundException::class);
})->with([
    'of a colleague' => [fn () => spent(ExpenseRequest::factory()->reimbursement()->status(RequestStatus::InReview)->create(['tenant_id' => test()->tenant->id]), test()->taxi, 100_00, LineStatus::Rejected)],
    'of another company' => [fn () => ExpenseLine::factory()->actual()->create(['status' => LineStatus::Rejected, 'rejection_reason' => 'No.'])],
]);

it('takes out no estimate of an advance', function (): void {
    $advance = ExpenseRequest::factory()->status(RequestStatus::Released)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    $estimate = ExpenseLine::factory()->create(['tenant_id' => $this->tenant->id, 'request_id' => $advance->id, 'category_id' => $this->hotel->id]);

    expect(lineRefusal(fn () => removeLine($estimate)))->toBe('line_closed')
        ->and($estimate->fresh()?->phase)->toBe(LinePhase::Estimate);
});

// The proof of an advance (diseño §5.1): once its money was given, the person adds what they really spent, each with its
// receipt, and sends it for accounting to review.

/** The advance of $5,000 of Ana, released on Thursday 5 November, for a trip from Monday 9 to Wednesday 11. */
function released(int $cents = 5_000_00): ExpenseRequest
{
    $advance = ExpenseRequest::factory()->status(RequestStatus::Released)->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id, 'amount_cents' => $cents, 'released_cents' => $cents]);
    ExpenseLine::factory()->create(['tenant_id' => test()->tenant->id, 'request_id' => $advance->id, 'category_id' => test()->hotel->id, 'amount_cents' => $cents]);

    return $advance;
}

function addProof(ExpenseRequest $advance, ExpenseCategory $category, int $cents, string $spentOn = '2026-11-10', ?string $employeeId = null): ExpenseLine
{
    return resolve(AddProofLine::class)->handle($advance->id, $employeeId ?? test()->ana->id, new LineDraft($category->id, $cents, CarbonImmutable::parse($spentOn), 'Cena con el cliente', photo: proofPhoto(), overrunReason: 'Solo quedaba esa mesa.'));
}

function submitProof(ExpenseRequest $advance, ?string $employeeId = null): ExpenseRequest
{
    return resolve(SubmitProof::class)->handle($advance->id, $employeeId ?? test()->ana->id);
}

it('adds what was spent to a released advance, with its receipt, waiting for accounting', function (): void {
    $advance = released();

    $line = addProof($advance, $this->hotel, 4_000_00)->fresh();

    expect($line?->only(['phase', 'status', 'amount_cents', 'description', 'deductible']))->toBe(['phase' => LinePhase::Actual, 'status' => LineStatus::Pending, 'amount_cents' => 4_000_00, 'description' => 'Cena con el cliente', 'deductible' => false])
        ->and($line?->spent_on?->toDateString())->toBe('2026-11-10')
        ->and($line?->photo_path)->not->toBeNull()
        ->and($advance->refresh()->only(['status', 'amount_cents']))->toBe(['status' => RequestStatus::Released, 'amount_cents' => 5_000_00]);
});

it('keeps only what was spent paid by the company: the database refuses an estimate paid so, or paid some other way', function (string $phase, string $paidWith, string $constraint): void {
    $line = ExpenseLine::factory()->create(['tenant_id' => $this->tenant->id, 'category_id' => $this->hotel->id, 'phase' => $phase, 'spent_on' => '2026-11-10']);

    expect(fn () => DB::transaction(fn () => DB::table('expense_lines')->where('id', $line->id)->update(['paid_with' => $paidWith])))->toThrow(QueryException::class, $constraint);
})->with([
    'an estimate on the card' => ['estimate', 'company_card', 'expense_lines_paid_with_spent'],
    'spent in some other way' => ['actual', 'cash', 'expense_lines_paid_with_known'],
]);

it('keeps what was spent without its receipt yet, marked only by the cap of its category and without asking why (P14)', function (int $cents, array $kept): void {
    $policy = App\Modules\Expenses\Models\ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'no_invoice_cap_cents' => 1_00, 'no_invoice_request_cap_cents' => 1_00]);
    App\Modules\Expenses\Models\ExpensePolicyCap::factory()->create(['tenant_id' => $this->tenant->id, 'policy_id' => $policy->id, 'category_id' => $this->hotel->id, 'max_cents' => 1_500_00]);

    $line = resolve(AddProofLine::class)->handle(released()->id, $this->ana->id, new LineDraft($this->hotel->id, $cents, CarbonImmutable::parse('2026-11-10')));

    expect($line->fresh()?->only(['status', 'amount_cents', 'exceeds_policy', 'overrun_reason', 'deductible', 'xml_path', 'pdf_path', 'photo_path']))->toBe($kept)
        ->and(Storage::disk('fake-expense_files')->allFiles())->toBe([]);
})->with([
    'within its category' => [1_500_00, ['status' => LineStatus::Pending, 'amount_cents' => 1_500_00, 'exceeds_policy' => false, 'overrun_reason' => null, 'deductible' => false, 'xml_path' => null, 'pdf_path' => null, 'photo_path' => null]],
    'past it' => [1_500_01, ['status' => LineStatus::Pending, 'amount_cents' => 1_500_01, 'exceeds_policy' => true, 'overrun_reason' => null, 'deductible' => false, 'xml_path' => null, 'pdf_path' => null, 'photo_path' => null]],
]);

// P14: why it goes past is asked once the proof is sent, never as each expense is added, so what the phone kept without
// signal is never left out for lack of it. The company wallet is never held to the caps without invoice (C-27).
it('adds what goes past the policy with its receipt without why, and sends no proof without it, never asking it of the company wallet', function (PaidWith $paidWith, bool $exceeds): void {
    App\Modules\Expenses\Models\ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'no_invoice_cap_cents' => 300_00]);
    $advance = released();

    $line = resolve(AddProofLine::class)->handle($advance->id, $this->ana->id, new LineDraft($this->taxi->id, 300_01, CarbonImmutable::parse('2026-11-10'), photo: proofPhoto(), overrunReason: '  ', paidWith: $paidWith));

    expect($line->fresh()?->only(['exceeds_policy', 'overrun_reason']))->toBe(['exceeds_policy' => $exceeds, 'overrun_reason' => null]);

    try {
        submitProof($advance);
        $refusals = [];
    } catch (DraftsRefused $refused) {
        $refusals = $refused->refusals;
    }

    expect($refusals)->toBe($exceeds ? [['id' => $line->id, 'reason' => 'overrun_reason_missing']] : []);
})->with([
    'her own money' => [PaidWith::Own, true],
    'the company wallet' => [PaidWith::CompanyWallet, false],
]);

it('keeps the why already written of what goes past its category without its receipt yet', function (?string $written, ?string $kept): void {
    App\Modules\Expenses\Models\ExpensePolicyCap::factory()->create(['tenant_id' => $this->tenant->id, 'policy_id' => App\Modules\Expenses\Models\ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id])->id, 'category_id' => $this->hotel->id, 'max_cents' => 1_500_00]);

    $line = resolve(AddProofLine::class)->handle(released()->id, $this->ana->id, new LineDraft($this->hotel->id, 1_500_01, CarbonImmutable::parse('2026-11-10'), overrunReason: $written));

    expect($line->fresh()?->overrun_reason)->toBe($kept);
})->with([
    'written' => ['  Era el único  ', 'Era el único'],
    'blank' => ['  ', null],
    'none' => [null, null],
]);

it('writes down no why of what stays within its policy', function (): void {
    $line = resolve(AddProofLine::class)->handle(released()->id, $this->ana->id, new LineDraft($this->hotel->id, 100_00, CarbonImmutable::parse('2026-11-10'), overrunReason: 'Era el único'));

    expect($line->fresh()?->overrun_reason)->toBeNull();
});

function addProofAs(string $id, ExpenseRequest $advance, int $cents = 4_000_00): ExpenseLine
{
    return resolve(AddProofLine::class)->handle($advance->id, test()->ana->id, new LineDraft(test()->hotel->id, $cents, CarbonImmutable::parse('2026-11-10'), photo: proofPhoto()), $id);
}

it('adds what was spent under the id the phone gave it', function (): void {
    $id = (string) Str::uuid();

    expect(addProofAs($id, released())->id)->toBe($id)
        ->and(ExpenseLine::query()->whereKey($id)->sole()->phase)->toBe(LinePhase::Actual);
});

it('gives back what it added under the same id, keeping nothing twice, even once the proof was sent', function (?RequestStatus $then): void {
    $advance = released();
    $id = (string) Str::uuid();
    $first = addProofAs($id, $advance);
    $then === null ?: $advance->forceFill(['status' => $then])->save();
    Log::spy();

    $again = addProofAs($id, $advance, 999_00);

    expect($again->is($first))->toBeTrue()
        ->and($again->amount_cents)->toBe(4_000_00)
        ->and(ExpenseLine::query()->where('phase', LinePhase::Actual)->count())->toBe(1)
        ->and(Storage::disk('fake-expense_files')->allFiles())->toHaveCount(1);
    Log::shouldNotHaveReceived('info');
})->with([
    'still being proven' => [null],
    'sent for review' => [RequestStatus::InReview],
]);

it('never reaches an id of something else, of this company or another', function (Closure $id): void {
    $advance = released();
    $taken = $id($advance);

    expect(fn () => addProofAs($taken, $advance))->toThrow(ModelNotFoundException::class)
        ->and(ExpenseLine::query()->where('request_id', $advance->id)->where('phase', LinePhase::Actual)->count())->toBe(0)
        ->and(Storage::disk('fake-expense_files')->allFiles())->toBe([]);
})->with([
    'a line of another advance of hers' => [fn (): string => ExpenseLine::factory()->actual()->create(['tenant_id' => test()->tenant->id, 'request_id' => released()->id, 'category_id' => test()->taxi->id])->id],
    'a line of a colleague' => [fn (): string => ExpenseLine::factory()->actual()->create(['tenant_id' => test()->tenant->id, 'category_id' => test()->taxi->id])->id],
    'a line of another company' => [fn (): string => ExpenseLine::factory()->actual()->create()->id],
    'an expense she keeps to ask for later' => [fn (): string => App\Modules\Expenses\Models\ExpenseDraft::factory()->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id, 'category_id' => test()->taxi->id])->id],
    'an expense kept in another company' => [fn (): string => App\Modules\Expenses\Models\ExpenseDraft::factory()->create()->id],
]);

it('never reaches an id another company took between its check and its save', function (): void {
    $id = (string) Str::uuid();
    $other = Tenant::factory()->create();
    ExpenseLine::creating(function () use ($id, $other): void {
        ExpenseLine::withoutEvents(fn () => ExpenseLine::factory()->actual()->create(['id' => $id, 'tenant_id' => $other->id]));
    });

    expect(fn () => addProofAs($id, released()))->toThrow(ModelNotFoundException::class)
        ->and(Storage::disk('fake-expense_files')->allFiles())->toBe([]);
});

it('lets any other violation through while adding what was spent', function (): void {
    $advance = released();
    ExpenseLine::creating(function (ExpenseLine $line): void {
        ExpenseLine::withoutEvents(fn () => ExpenseLine::factory()->actual()->create(['tenant_id' => $line->tenant_id, 'receipt_sha256' => str_repeat('b', 64)]));
        $line->forceFill(['receipt_sha256' => str_repeat('b', 64)]);
    });

    expect(fn () => addProofAs((string) Str::uuid(), $advance))->toThrow(UniqueConstraintViolationException::class, 'expense_lines_receipt_once');
});

it('refuses what cannot be proven, and keeps nothing', function (Closure $draft, string $refusal): void {
    $advance = released();

    expect(lineRefusal(fn () => resolve(AddProofLine::class)->handle($advance->id, $this->ana->id, $draft())))->toBe($refusal)
        ->and(ExpenseLine::query()->where('phase', LinePhase::Actual)->count())->toBe(0)
        ->and(Storage::disk('fake-expense_files')->allFiles())->toBe([]);
})->with([
    'no day' => [fn () => new LineDraft(test()->hotel->id, 100_00, photo: proofPhoto()), 'spent_on_missing'],
    'after today' => [fn () => new LineDraft(test()->hotel->id, 100_00, CarbonImmutable::parse('2026-11-21'), photo: proofPhoto()), 'spent_on_future'],
    'nothing' => [fn () => new LineDraft(test()->hotel->id, 0, CarbonImmutable::parse('2026-11-10'), photo: proofPhoto()), 'amount_not_positive'],
    'an archived category' => [fn () => new LineDraft(ExpenseCategory::factory()->create(['tenant_id' => test()->tenant->id, 'archived_at' => now()])->id, 100_00, CarbonImmutable::parse('2026-11-10'), photo: proofPhoto()), 'category_unavailable'],
    'an invoice it cannot read, to take its category from' => [fn () => new LineDraft('', 100_00, CarbonImmutable::parse('2026-11-10'), xml: sys_get_temp_dir().'/gone-invoice.xml'), 'receipt_unreadable'],
]);

it('adds nothing to an advance that is not being proven, nor to a reimbursement', function (Closure $request): void {
    expect(lineRefusal(fn () => addProof($request(), $this->taxi, 100_00)))->toBe('line_closed');
})->with([
    'sent for review' => [fn () => ExpenseRequest::factory()->status(RequestStatus::InReview)->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id])],
    'with accounting' => [fn () => ExpenseRequest::factory()->status(RequestStatus::AwaitingAccounting)->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id])],
    'a reimbursement' => [fn () => inReview()],
]);

it('adds nothing to the advance of someone else', function (): void {
    $other = ExpenseRequest::factory()->status(RequestStatus::Released)->create(['tenant_id' => $this->tenant->id]);

    expect(fn () => addProof($other, $this->taxi, 100_00))->toThrow(ModelNotFoundException::class);
});

it('takes at most twenty lines of proof', function (): void {
    $advance = released();
    ExpenseLine::factory()->actual()->count(19)->create(['tenant_id' => $this->tenant->id, 'request_id' => $advance->id, 'category_id' => $this->taxi->id]);

    expect(lineRefusal(fn () => addProof($advance, $this->taxi, 100_00)))->toBeNull()
        ->and(lineRefusal(fn () => addProof($advance, $this->taxi, 100_00)))->toBe('too_many_lines');
});

it('marks a line of proof above the cap of its category and still keeps it', function (): void {
    App\Modules\Expenses\Models\ExpensePolicyCap::factory()->create(['tenant_id' => $this->tenant->id, 'policy_id' => App\Modules\Expenses\Models\ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id])->id, 'category_id' => $this->hotel->id, 'max_cents' => 1_500_00]);

    $line = addProof(released(), $this->hotel, 1_500_01);

    expect($line->exceeds_policy)->toBeTrue()->and($line->overrun_reason)->toBe('Solo quedaba esa mesa.');
});

it('counts of its advance without invoice only what was spent up to its day', function (string $day, array $kept): void {
    App\Modules\Expenses\Models\ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'no_invoice_request_cap_cents' => 500_00]);
    $advance = released();
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $advance->id, 'category_id' => $this->taxi->id, 'amount_cents' => 300_00, 'photo_path' => 'receipts/t.jpg', 'spent_on' => $day]);

    expect(addProof($advance, $this->taxi, 300_00)->only(['exceeds_policy', 'overrun_reason']))->toBe($kept);
})->with([
    'spent the same day' => ['2026-11-10', ['exceeds_policy' => true, 'overrun_reason' => 'Solo quedaba esa mesa.']],
    'spent the day after' => ['2026-11-11', ['exceeds_policy' => false, 'overrun_reason' => null]],
]);

it('lets the person take out a line of proof before sending it', function (): void {
    $advance = released();
    $line = addProof($advance, $this->hotel, 4_000_00);

    removeLine($line);

    expect(ExpenseLine::query()->whereKey($line->id)->exists())->toBeFalse()
        ->and(Storage::disk('fake-expense_files')->allFiles())->toBe([])
        ->and($advance->refresh()->amount_cents)->toBe(5_000_00);
});

it('sends the proof to accounting', function (): void {
    memberOf($this->tenant, TenantRole::Accounting);
    $advance = released();
    addProof($advance, $this->hotel, 4_000_00);

    expect(submitProof($advance)->refresh()->status)->toBe(RequestStatus::InReview);
    Queue::assertPushed(ExpenseToAccounting::class, fn (ExpenseToAccounting $job): bool => $job->requestId === $advance->id && $job->status === RequestStatus::InReview);
});

it('starts the review of the proof as a new step of accounting: its days count from today, and the owner may be told again', function (): void {
    $advance = released();
    $advance->update(['step_started_on' => '2026-11-02', 'owner_alerted_at' => '2026-11-06 06:50:00']);
    addProof($advance, $this->hotel, 4_000_00);

    $advance = submitProof($advance)->refresh();

    expect($advance->step_started_on->toDateString())->toBe('2026-11-20')
        ->and($advance->owner_alerted_at)->toBeNull();
});

it('sends no proof without what was spent, even after taking it all out', function (): void {
    $advance = released();
    expect(lineRefusal(fn () => submitProof($advance)))->toBe('no_lines');

    removeLine(addProof($advance, $this->hotel, 4_000_00));

    expect(lineRefusal(fn () => submitProof($advance)))->toBe('no_lines')
        ->and($advance->refresh()->status)->toBe(RequestStatus::Released);
});

// Final ruling #3: «No gasté nada». The person says so on purpose, from its own button: the whole advance is to be returned.
it('leaves an advance whose person spent nothing of it to be returned whole, and tells them', function (): void {
    $advance = released();

    resolve(DeclareNothingSpent::class)->handle($advance->id, $this->ana->id);

    expect($advance->refresh()->status)->toBe(RequestStatus::Approved)
        ->and($advance->statusLabel())->toBe('Por devolver')
        ->and(ProofClosing::owed($advance))->toBe(5_000_00);
    Queue::assertPushed(ExpenseDecided::class, fn (ExpenseDecided $job): bool => $job->requestId === $advance->id && $job->status === RequestStatus::Approved);

    confirmReturn($advance);
    expect($advance->refresh()->only(['status', 'returned_cents']))->toBe(['status' => RequestStatus::Settled, 'returned_cents' => 5_000_00]);
});

it('says nothing was spent only of the person\'s own released advance without what was spent', function (Closure $request, string $refusal): void {
    $advance = $request();

    expect(lineRefusal(fn () => resolve(DeclareNothingSpent::class)->handle($advance->id, $this->ana->id)))->toBe($refusal)
        ->and($advance->refresh()->status)->not->toBe(RequestStatus::Approved);
})->with([
    'with something spent' => [function (): ExpenseRequest {
        $advance = released();
        addProof($advance, test()->hotel, 1_000_00);

        return $advance;
    }, 'lines_added'],
    'its proof sent' => [fn () => ExpenseRequest::factory()->status(RequestStatus::InReview)->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id]), 'line_closed'],
    'a reimbursement' => [fn () => ExpenseRequest::factory()->reimbursement()->status(RequestStatus::InReview)->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id]), 'line_closed'],
]);

it('says nothing was spent of no advance of someone else', function (): void {
    expect(fn () => resolve(DeclareNothingSpent::class)->handle(released()->id, Employee::factory()->create(['tenant_id' => $this->tenant->id])->id))->toThrow(ModelNotFoundException::class);
});

it('sends the proof once, and only of the person\'s own advance', function (): void {
    $advance = released();
    addProof($advance, $this->hotel, 4_000_00);
    submitProof($advance);

    expect(lineRefusal(fn () => submitProof($advance)))->toBe('line_closed')
        ->and(fn () => submitProof(released(), Employee::factory()->create(['tenant_id' => $this->tenant->id])->id))->toThrow(ModelNotFoundException::class);
});

/** The photo of a ticket, a different one each time: the same file never proves two lines (money M6). */
function proofPhoto(): string
{
    static $tickets = 0;
    $image = imagecreatetruecolor(4, 4);
    imagesetpixel($image, 0, 0, ++$tickets);
    $path = tempnam(sys_get_temp_dir(), 'ticket') ?: throw new RuntimeException('No temporary file.');
    imagepng($image, $path);

    return $path;
}

/** A line of what was spent of `$advance` on `$day`, with a ticket unless said, past nothing unless its policy says so. */
function proofTicket(ExpenseRequest $advance, int $cents, string $day, bool $receipt = true, array $with = []): ExpenseLine
{
    return ExpenseLine::factory()->actual()->create(['tenant_id' => test()->tenant->id, 'request_id' => $advance->id, 'category_id' => test()->taxi->id, 'amount_cents' => $cents, 'spent_on' => $day, 'photo_path' => $receipt ? 'receipts/t.jpg' : null, ...$with]);
}

it('sends no proof with a line still without its receipt, nor past the policy without why: all of them at once, by their ids', function (): void {
    App\Modules\Expenses\Models\ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'no_invoice_cap_cents' => 300_00]);
    $advance = released();
    $past = proofTicket($advance, 300_01, '2026-11-09');
    $within = proofTicket($advance, 300_00, '2026-11-08');
    $waiting = proofTicket($advance, 100_00, '2026-11-10', receipt: false);

    expect(fn () => submitProof($advance))->toThrow(fn (DraftsRefused $refused) => expect($refused->refusals)->toBe([
        ['id' => $past->id, 'reason' => 'overrun_reason_missing'],
        ['id' => $waiting->id, 'reason' => 'receipt_missing'],
    ]))
        ->and($advance->refresh()->status)->toBe(RequestStatus::Released)
        ->and($within->refresh()->exceeds_policy)->toBeFalse();
});

it('reads every line by the policy as the proof is sent, what goes before without invoice counted in the order of its days', function (): void {
    App\Modules\Expenses\Models\ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'no_invoice_request_cap_cents' => 500_00]);
    $advance = released();
    // Added out of the order of their days: the one that goes past is the last spent, whatever came first.
    $third = proofTicket($advance, 200_00, '2026-11-10', with: ['exceeds_policy' => false]);
    $first = proofTicket($advance, 200_00, '2026-11-08', with: ['exceeds_policy' => true, 'overrun_reason' => 'Era de noche']);
    $second = proofTicket($advance, 200_00, '2026-11-09');

    expect(fn () => submitProof($advance))->toThrow(fn (DraftsRefused $refused) => expect($refused->refusals)->toBe([['id' => $third->id, 'reason' => 'overrun_reason_missing']]));

    resolve(SubmitProof::class)->handle($advance->id, $this->ana->id, [$third->id => '  Faltaba la cena  ', $first->id => 'Otra']);

    expect($advance->refresh()->status)->toBe(RequestStatus::InReview)
        ->and(collect([$first, $second, $third])->map(fn (ExpenseLine $line): array => $line->refresh()->only(['exceeds_policy', 'overrun_reason']))->all())->toBe([
            ['exceeds_policy' => false, 'overrun_reason' => 'Era de noche'],
            ['exceeds_policy' => false, 'overrun_reason' => null],
            ['exceeds_policy' => true, 'overrun_reason' => 'Faltaba la cena'],
        ]);
});

it('keeps the why a line already had, a blank one sent now never wiping it', function (): void {
    App\Modules\Expenses\Models\ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'no_invoice_cap_cents' => 300_00]);
    $advance = released();
    $line = proofTicket($advance, 300_01, '2026-11-09', with: ['overrun_reason' => 'Era de noche']);

    resolve(SubmitProof::class)->handle($advance->id, $this->ana->id, [$line->id => '   ']);

    expect($line->refresh()->only(['exceeds_policy', 'overrun_reason']))->toBe(['exceeds_policy' => true, 'overrun_reason' => 'Era de noche']);
});

it('never holds to the caps without invoice an invoice, nor what the company wallet paid', function (array $with): void {
    App\Modules\Expenses\Models\ExpensePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'no_invoice_cap_cents' => 1_00]);
    $advance = released();
    $line = proofTicket($advance, 300_01, '2026-11-09', with: $with);

    expect(submitProof($advance)->status)->toBe(RequestStatus::InReview)
        ->and($line->refresh()->exceeds_policy)->toBeFalse();
})->with([
    'an invoice' => [['cfdi_uuid' => '5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b', 'issuer_rfc' => 'AAA010101AAA', 'receiver_rfc' => 'XAXX010101000', 'cfdi_total_cents' => 300_01, 'xml_path' => 'receipts/f.xml']],
    'the company wallet' => [['paid_with' => PaidWith::CompanyWallet]],
]);

// Settling an advance (diseño §5.1): once accounting accepted every receipt of its proof, what was proven is set against
// what was given. What is left over is recorded as returned; what is missing is asked for as a reimbursement tied to the
// advance, which goes through the managers with the threshold set against the advance and the shortfall together.

/** The advance of Ana proven with these receipts and sent to accounting, the money given being $5,000. */
function proven(int ...$cents): ExpenseRequest
{
    $advance = released();

    foreach ($cents as $amount) {
        addProof($advance, test()->hotel, $amount);
    }

    return submitProof($advance);
}

function acceptAll(ExpenseRequest $request, ?Decider $by = null): void
{
    foreach (ExpenseLine::query()->where('request_id', $request->id)->where('phase', LinePhase::Actual)->where('status', LineStatus::Pending)->get() as $line) {
        reviewLine($line, true, $by);
    }
}

it('waits for the $800 left over of an advance of $5,000 proven with $4,200, and settles it once accounting confirms their return', function (): void {
    $advance = proven(3_000_00, 1_200_00);
    reviewLine(ExpenseLine::query()->where('request_id', $advance->id)->where('amount_cents', 3_000_00)->sole(), true);
    expect($advance->refresh()->status)->toBe(RequestStatus::InReview);

    acceptAll($advance);

    expect($advance->refresh()->only(['status', 'returned_cents', 'settled_at', 'settled_by']))->toBe(['status' => RequestStatus::Approved, 'returned_cents' => null, 'settled_at' => null, 'settled_by' => null])
        ->and(ExpenseRequest::query()->where('parent_request_id', $advance->id)->exists())->toBeFalse();

    $this->travel(2)->days();
    confirmReturn($advance);

    expect($advance->refresh()->only(['status', 'returned_cents', 'settled_by']))->toBe(['status' => RequestStatus::Settled, 'returned_cents' => 800_00, 'settled_by' => SettledBy::Returned])
        ->and($advance->settled_at?->toIso8601String())->toBe(now()->toIso8601String());
    expect(AuditEntry::query()->where('event', 'expenses.return_confirmed')->sole()->metadata)->toEqual(['employee_id' => $this->ana->id, 'returned_cents' => 800_00]);
});

/** The advance of Ana of `$given` proven with these receipts, each `[cents, how it was paid]`, sent and accepted whole. */
function provenPaid(int $given, array ...$receipts): ExpenseRequest
{
    $advance = released($given);

    foreach ($receipts as [$cents, $paidWith]) {
        resolve(AddProofLine::class)->handle($advance->id, test()->ana->id, new LineDraft(test()->hotel->id, $cents, CarbonImmutable::parse('2026-11-10'), photo: proofPhoto(), overrunReason: 'Solo quedaba esa.', paidWith: $paidWith));
    }

    acceptAll(submitProof($advance));

    return $advance->refresh();
}

// What the company paid, with its card or its wallet, is never owed to the person (C-27): it is not set against the advance.
it('waits for the $400 left over of an advance of $1,000 proven with $600 of the person and $500 on the company card', function (): void {
    $advance = provenPaid(1_000_00, [600_00, PaidWith::Own], [500_00, PaidWith::CompanyCard]);

    expect($advance->status)->toBe(RequestStatus::Approved)
        ->and(ProofClosing::proven($advance->id))->toBe(600_00)
        ->and(ProofClosing::owed($advance))->toBe(400_00)
        ->and(ExpenseRequest::query()->where('parent_request_id', $advance->id)->exists())->toBeFalse();

    confirmReturn($advance);
    expect($advance->refresh()->returned_cents)->toBe(400_00);
});

it('leaves an advance spent only on the company card and wallet to be returned whole', function (): void {
    $advance = provenPaid(1_000_00, [700_00, PaidWith::CompanyCard], [300_00, PaidWith::CompanyWallet]);

    expect($advance->status)->toBe(RequestStatus::Approved)->and(ProofClosing::owed($advance))->toBe(1_000_00);
});

it('asks for what the advance did not cover of the person\'s own money only, never of what the company paid', function (): void {
    $advance = provenPaid(1_000_00, [1_200_00, PaidWith::Own], [500_00, PaidWith::CompanyWallet]);

    expect($advance->status)->toBe(RequestStatus::Settled)
        ->and(ExpenseRequest::query()->where('parent_request_id', $advance->id)->sole()->amount_cents)->toBe(200_00);
});

it('settles an advance proven to the cent with nothing to return', function (): void {
    $advance = proven(5_000_00);

    acceptAll($advance);

    expect($advance->refresh()->only(['status', 'returned_cents', 'settled_by']))->toBe(['status' => RequestStatus::Settled, 'returned_cents' => null, 'settled_by' => SettledBy::Proven]);
});

it('asks for the $600 missing as a reimbursement tied to the advance, with the threshold on $5,600, and settles the advance', function (): void {
    ExpenseSetting::factory()->create(['tenant_id' => $this->tenant->id, 'approval_levels' => 1, 'threshold_cents' => 5_500_00]);
    $boss = Employee::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->ana->forceFill(['manager_id' => $boss->id])->save();
    $advance = proven(4_000_00, 1_600_00);

    acceptAll($advance);

    $child = ExpenseRequest::query()->where('parent_request_id', $advance->id)->sole();
    expect($advance->refresh()->only(['status', 'returned_cents', 'settled_by']))->toBe(['status' => RequestStatus::Settled, 'returned_cents' => null, 'settled_by' => SettledBy::Proven])
        ->and($child->only(['kind', 'status', 'employee_id', 'amount_cents', 'required_levels', 'current_level', 'approver_employee_id', 'reason', 'project_id']))->toBe([
            'kind' => RequestKind::Reimbursement, 'status' => RequestStatus::AwaitingManager, 'employee_id' => $this->ana->id, 'amount_cents' => 600_00,
            // $600 alone is under the threshold; the advance and the shortfall together are not.
            'required_levels' => 2, 'current_level' => 1, 'approver_employee_id' => $boss->id, 'reason' => $advance->reason, 'project_id' => null,
        ])
        ->and($child->only(['starts_on', 'ends_on']))->toEqual($advance->only(['starts_on', 'ends_on']));
    Queue::assertPushed(ExpenseToApprove::class, fn (ExpenseToApprove $job): bool => $job->requestId === $child->id);
});

it('keeps one reimbursement of a shortfall per advance: the database refuses a second one', function (): void {
    $advance = proven(5_600_00);
    acceptAll($advance);
    $child = ExpenseRequest::query()->where('parent_request_id', $advance->id)->sole();

    expect(fn () => DB::transaction(fn () => ExpenseRequest::factory()->reimbursement()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'parent_request_id' => $advance->id])))
        ->toThrow(UniqueConstraintViolationException::class, 'expense_requests_one_shortfall');
    expect(ExpenseRequest::query()->where('parent_request_id', $advance->id)->pluck('id')->all())->toBe([$child->id]);
});

it('approves the reimbursement of a shortfall once its managers are done: its receipts were already accepted', function (): void {
    $boss = Employee::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->ana->forceFill(['manager_id' => $boss->id])->save();
    $advance = proven(5_600_00);
    acceptAll($advance);
    $child = ExpenseRequest::query()->where('parent_request_id', $advance->id)->sole();

    resolve(App\Modules\Expenses\Actions\DecideAsManager::class)->handle($child->id, true, Decider::manager($boss->id));

    expect($child->refresh()->status)->toBe(RequestStatus::Approved);
    Queue::assertPushed(ExpenseDecided::class, fn (ExpenseDecided $job): bool => $job->requestId === $child->id && $job->status === RequestStatus::Approved);
});

it('approves the reimbursement of a shortfall at once when nobody of the chain can take it', function (): void {
    $advance = proven(5_600_00);

    acceptAll($advance);

    expect(ExpenseRequest::query()->where('parent_request_id', $advance->id)->sole()->status)->toBe(RequestStatus::Approved);
});

it('settles an advance once when two accountants accept its last receipt at once', function (): void {
    $advance = proven(5_600_00);
    $last = ExpenseLine::query()->where('request_id', $advance->id)->where('phase', LinePhase::Actual)->sole();
    reviewLine($last, true);

    // The second waits for the first, and finds the advance settled.
    expect(fn () => reviewLine($last, true, Decider::accountant(accountantOf($this->tenant)->id)))->toThrow(AlreadyDecided::class);
    expect(ExpenseRequest::query()->where('parent_request_id', $advance->id)->count())->toBe(1);
});

it('closes the proof of an advance when the person takes out its last rejected receipt', function (): void {
    $advance = proven(4_200_00, 300_00);
    reviewLine(ExpenseLine::query()->where('request_id', $advance->id)->where('amount_cents', 300_00)->sole(), false);
    reviewLine(ExpenseLine::query()->where('request_id', $advance->id)->where('amount_cents', 4_200_00)->sole(), true);

    removeLine(ExpenseLine::query()->where('request_id', $advance->id)->where('amount_cents', 300_00)->sole());

    // A rejected receipt never counts as proven: taken out, the $800 left over are to be returned.
    expect($advance->refresh()->status)->toBe(RequestStatus::Approved);
    expect(confirmReturn($advance)->refresh()->returned_cents)->toBe(800_00);
});

// Paying a reimbursement (diseño §5.1): the platform moves no money; accounting records that it was paid.

function markPaid(ExpenseRequest $request, ?Decider $by = null): ExpenseRequest
{
    return resolve(MarkPaid::class)->handle($request->id, $by ?? Decider::accountant(test()->carla->id));
}

it('rejects the hotel, takes its new receipt, approves the reimbursement and marks it paid', function (): void {
    $request = inReview();
    reviewLine(lineOf($request, $this->taxi), true);
    $hotel = reviewLine(lineOf($request, $this->hotel), false, reason: 'La foto no se lee.');

    resolve(AttachReceipt::class)->replace($hotel->id, $this->ana->id, null, null, proofPhoto());
    expect($hotel->fresh()?->status)->toBe(LineStatus::Pending);
    reviewLine(lineOf($request, $this->hotel), true);
    expect($request->refresh()->status)->toBe(RequestStatus::Approved);

    markPaid($request);

    expect($request->refresh()->status)->toBe(RequestStatus::Settled)
        ->and($request->settled_by)->toBe(SettledBy::Paid)
        ->and($request->settled_at?->toIso8601String())->toBe(now()->toIso8601String());
    expect(AuditEntry::query()->where('event', 'expenses.marked_paid')->sole()->metadata)->toEqual(['employee_id' => $this->ana->id, 'kind' => 'reimbursement', 'amount_cents' => 3_350_00, 'paid_cents' => 3_350_00]);
});

it('keeps the owner marking it paid in place of accounting in the audit trail', function (): void {
    $request = ExpenseRequest::factory()->reimbursement()->status(RequestStatus::Approved)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);

    markPaid($request, Decider::owner($this->owner->id));

    $entry = AuditEntry::query()->sole();
    expect($entry->event)->toBe('expenses.decided_by_owner')
        ->and($entry->metadata)->toEqual(['employee_id' => $this->ana->id, 'kind' => 'reimbursement', 'amount_cents' => 4_200_00, 'paid_cents' => 4_200_00, 'paid' => true]);
});

it('marks paid only an approved reimbursement, once', function (Closure $request): void {
    $request = $request();

    expect(fn () => markPaid($request))->toThrow(AlreadyDecided::class);
    expect(AuditEntry::query()->count())->toBe(0);
})->with([
    'still in review' => [fn () => inReview()],
    'already paid' => [fn () => ExpenseRequest::factory()->reimbursement()->status(RequestStatus::Settled)->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id])],
    'an advance' => [fn () => ExpenseRequest::factory()->status(RequestStatus::Settled)->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id])],
]);

it('never lets an accountant mark paid what they asked for themself, nor anyone of another company', function (): void {
    $request = ExpenseRequest::factory()->reimbursement()->status(RequestStatus::Approved)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    $this->carla->forceFill(['email' => 'ana@acme.test'])->save();

    expect(fn () => markPaid($request))->toThrow(AuthorizationException::class);

    workIn(Tenant::factory()->create());
    expect(fn () => markPaid($request, Decider::owner($this->owner->id)))->toThrow(ModelNotFoundException::class);
});

function confirmReturn(ExpenseRequest $advance, ?Decider $by = null): ExpenseRequest
{
    return resolve(ConfirmReturn::class)->handle($advance->id, $by ?? Decider::accountant(test()->carla->id));
}

/** An advance of Ana whose proof left $800 over, waiting for their return. */
function owing(): ExpenseRequest
{
    $advance = proven(4_200_00);
    acceptAll($advance);

    return $advance->refresh();
}

it('keeps the owner confirming a return in place of accounting in the audit trail', function (): void {
    confirmReturn(owing(), Decider::owner($this->owner->id));

    $entry = AuditEntry::query()->where('event', 'expenses.decided_by_owner')->sole();
    expect($entry->metadata)->toEqual(['employee_id' => $this->ana->id, 'returned_cents' => 800_00, 'returned' => true]);
});

it('confirms a return once, and only of an advance waiting for it', function (Closure $request): void {
    $request = $request();

    expect(fn () => confirmReturn($request))->toThrow(AlreadyDecided::class);
})->with([
    'already settled' => [fn () => confirmReturn(owing())],
    'still in review' => [fn () => proven(4_200_00)],
]);

it('confirms no return of a reimbursement', function (): void {
    $reimbursement = ExpenseRequest::factory()->reimbursement()->status(RequestStatus::Approved)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);

    expect(fn () => confirmReturn($reimbursement))->toThrow(ValidationException::class, 'Un reembolso no se devuelve: márcalo como pagado.');
    expect($reimbursement->refresh()->status)->toBe(RequestStatus::Approved);
});

it('never lets an accountant confirm the return of what they asked for themself', function (): void {
    $this->carla->forceFill(['email' => 'ana@acme.test'])->save();
    $advance = proven(4_200_00);
    acceptAll($advance, Decider::accountant(accountantOf($this->tenant)->id));

    expect(fn () => confirmReturn($advance))->toThrow(AuthorizationException::class);
    expect($advance->refresh()->status)->toBe(RequestStatus::Approved);
});

it('marks no advance paid: one waiting for its return is confirmed, never paid', function (): void {
    $advance = owing();

    expect(fn () => markPaid($advance))->toThrow(ValidationException::class, 'Un anticipo no se paga: confirma su devolución.');
    expect($advance->refresh()->status)->toBe(RequestStatus::Approved)
        ->and(AuditEntry::query()->where('event', 'expenses.marked_paid')->exists())->toBeFalse();
});

// The person is told by email how their advance closed: what they owe, that it was settled, and what was missing.

it('tells the person what they owe once their proof is accepted, and that it was settled once the return is confirmed', function (): void {
    $advance = owing();
    Queue::assertPushed(ExpenseDecided::class, fn (ExpenseDecided $job): bool => $job->requestId === $advance->id && $job->status === RequestStatus::Approved);

    confirmReturn($advance);

    Queue::assertPushed(ExpenseDecided::class, fn (ExpenseDecided $job): bool => $job->requestId === $advance->id && $job->status === RequestStatus::Settled);
});

it('tells the person their advance was settled, and of the reimbursement of what was missing', function (int $cents): void {
    $boss = Employee::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->ana->forceFill(['manager_id' => $boss->id])->save();
    $advance = proven($cents);

    acceptAll($advance);

    Queue::assertPushed(ExpenseDecided::class, fn (ExpenseDecided $job): bool => $job->requestId === $advance->id && $job->status === RequestStatus::Settled);
})->with(['proven to the cent' => [5_000_00], 'with $600 missing' => [5_600_00]]);

it('tells no one the advance was settled before it was', function (): void {
    proven(4_200_00);

    Queue::assertNotPushed(ExpenseDecided::class);
});
