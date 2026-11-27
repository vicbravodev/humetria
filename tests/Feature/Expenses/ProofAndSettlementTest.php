<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Expenses\Actions\RemoveLine;
use App\Modules\Expenses\Actions\ReviewLine;
use App\Modules\Expenses\Enums\LinePhase;
use App\Modules\Expenses\Enums\LineStatus;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Exceptions\AlreadyDecided;
use App\Modules\Expenses\Exceptions\RequestRefused;
use App\Modules\Expenses\Jobs\ExpenseDecided;
use App\Modules\Expenses\Jobs\ExpenseReceiptRejected;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Support\Decider;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

mutates(ReviewLine::class, RemoveLine::class);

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
    $this->carla = memberOf($this->tenant, TenantRole::Accounting);
    $this->owner = ownerOf($this->tenant);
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
    $other = Decider::accountant(memberOf($this->tenant, TenantRole::Accounting)->id);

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
