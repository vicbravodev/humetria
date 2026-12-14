<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Expenses\Actions\ConfirmReturn;
use App\Modules\Expenses\Actions\ReleaseAdvance;
use App\Modules\Expenses\Actions\ReviewLine;
use App\Modules\Expenses\Actions\UndoPayment;
use App\Modules\Expenses\Actions\UndoReceiptReview;
use App\Modules\Expenses\Actions\UndoRejection;
use App\Modules\Expenses\Actions\UndoRelease;
use App\Modules\Expenses\Actions\UndoReturn;
use App\Modules\Expenses\Data\Decider;
use App\Modules\Expenses\Enums\ApprovalDecision;
use App\Modules\Expenses\Enums\LineStatus;
use App\Modules\Expenses\Enums\OverdueResolution;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Enums\ReversalKind;
use App\Modules\Expenses\Enums\SettledBy;
use App\Modules\Expenses\Exceptions\AlreadyDecided;
use App\Modules\Expenses\Models\ExpenseApproval;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Models\ExpenseReversal;
use App\Modules\Expenses\Models\ExpenseSetting;
use App\Modules\Expenses\Support\AccountingStep;
use App\Modules\Expenses\Support\ProofClosing;
use App\Modules\Expenses\Support\UndoStep;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

mutates(UndoPayment::class, UndoReturn::class, UndoReceiptReview::class, UndoRelease::class, UndoRejection::class);
mutates(UndoStep::class, AccountingStep::class);

// Accounting undoes one of its decisions (C-29): with its reason, within the term of the company, and only accounting
// learns of it. The person is never told (no mail, WhatsApp, push nor notice) and never reads the reason; the manager never
// undoes, and nobody undoes what is theirs.

beforeEach(function (): void {
    workIn($this->tenant = Tenant::factory()->create());
    // Monday 23 November 2026, 11:00 in Mexico City.
    $this->travelTo('2026-11-23 17:00:00');
    Queue::fake();
    Mail::fake();
    $this->ana = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Ana Solís', 'email' => 'ana@acme.test']);
    $this->carla = accountantOf($this->tenant);
    $this->owner = inRoster(ownerOf($this->tenant), $this->tenant);
});

const UNDO_REASON = 'Se marcó antes de la transferencia del banco.';

/** That nobody was told: no job of a notice, no mail. */
function toldNobody(): void
{
    Queue::assertNothingPushed();
    Mail::assertNothingOutgoing();
}

/** The term of the company to undo, in business days; null without a limit. */
function undoDays(?int $days): void
{
    ExpenseSetting::factory()->create(['tenant_id' => test()->tenant->id, 'undo_days' => $days]);
}

// The payment of a reimbursement.

/** A reimbursement of Ana of $4,200 marked paid on Friday 20 November. */
function paid(array $attributes = []): ExpenseRequest
{
    return ExpenseRequest::factory()->reimbursement()->status(RequestStatus::Settled)->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id, 'settled_at' => '2026-11-20 18:00:00', ...$attributes]);
}

function undoPayment(ExpenseRequest $request, ?Decider $by = null, string $reason = UNDO_REASON): ExpenseRequest
{
    return resolve(UndoPayment::class)->handle($request->id, $by ?? Decider::accountant(test()->carla->id), $reason);
}

it('undoes the payment of a reimbursement: approved again, to be paid, waiting from today', function (): void {
    $request = paid(['step_started_on' => '2026-11-10', 'owner_alerted_at' => '2026-11-18 15:00:00']);

    undoPayment($request);

    expect($request->refresh()->only(['status', 'settled_at', 'settled_by', 'owner_alerted_at']))->toBe(['status' => RequestStatus::Approved, 'settled_at' => null, 'settled_by' => null, 'owner_alerted_at' => null])
        ->and($request->step_started_on->toDateString())->toBe('2026-11-23');
    $reversal = ExpenseReversal::query()->sole();
    expect($reversal->only(['request_id', 'kind', 'line_id', 'line_status', 'approval_id', 'reason', 'undone_by_user_id']))
        ->toBe(['request_id' => $request->id, 'kind' => ReversalKind::Payment, 'line_id' => null, 'line_status' => null, 'approval_id' => null, 'reason' => UNDO_REASON, 'undone_by_user_id' => $this->carla->id])
        ->and($reversal->decided_at->toIso8601String())->toBe('2026-11-20T18:00:00+00:00')
        ->and($reversal->undone_at->toIso8601String())->toBe(now()->toIso8601String());
    toldNobody();
});

it('keeps the undo in the audit trail by its ids, never with the reason', function (Closure $by, bool $owner): void {
    $request = paid();

    undoPayment($request, $by());

    $entry = AuditEntry::query()->sole();
    expect($entry->event)->toBe('expenses.decision_undone')
        ->and($entry->metadata)->toEqual(['employee_id' => $this->ana->id, 'kind' => 'payment', 'reversal_id' => ExpenseReversal::query()->sole()->id, 'by_owner' => $owner]);
})->with([
    'accounting' => [fn (): Decider => Decider::accountant(test()->carla->id), false],
    'the owner' => [fn (): Decider => Decider::owner(test()->owner->id), true],
]);

it('logs the undo by its ids, never the reason', function (): void {
    $log = storage_path('logs/expenses-undo-'.getmypid().'.log');
    File::delete($log);
    config(['logging.default' => 'single', 'logging.channels.single.path' => $log, 'logging.channels.single.level' => 'debug']);
    Log::forgetChannel('single');
    $request = paid();

    undoPayment($request, reason: 'Pagado dos veces por error del oncólogo');

    $logged = File::get($log);
    File::delete($log);
    expect($logged)->toContain('"expenses.decision_undone"')->toContain($request->id)->toContain('"by_user_id":'.$this->carla->id)->not->toContain('oncólogo');
});

it('undoes a payment once: the second one is told it was answered', function (): void {
    $request = paid();
    undoPayment($request);

    expect(fn () => undoPayment($request))->toThrow(AlreadyDecided::class)
        ->and(ExpenseReversal::query()->count())->toBe(1);
});

it('undoes the payment only of a reimbursement paid', function (Closure $request, string $error): void {
    expect(fn () => undoPayment($request()))->toThrow($error)
        ->and(ExpenseReversal::query()->count())->toBe(0);
})->with([
    'still to be paid' => [fn () => ExpenseRequest::factory()->reimbursement()->status(RequestStatus::Approved)->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id]), AlreadyDecided::class],
    'an advance proven to the cent' => [fn () => ExpenseRequest::factory()->status(RequestStatus::Settled)->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id]), ValidationException::class],
    'an advance returned' => [fn () => ExpenseRequest::factory()->status(RequestStatus::Settled)->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id, 'settled_by' => SettledBy::Returned, 'returned_cents' => 800_00]), ValidationException::class],
]);

it('undoes within the term of the company, the last business day included, and never after', function (?int $days, string $now, bool $undone): void {
    undoDays($days);
    $this->travelTo($now);
    $request = paid();

    $undo = fn () => undoPayment($request);

    $undone ? $undo() : expect($undo)->toThrow(ValidationException::class, 'Ya pasó el plazo para deshacer esta decisión.');
    expect($request->refresh()->status)->toBe($undone ? RequestStatus::Approved : RequestStatus::Settled);
})->with([
    'no limit, a year later' => [null, '2027-11-23 17:00:00', true],
    // Friday 20 → Monday 23 is one business day.
    'one day, on its last day late in Mexico City' => [1, '2026-11-24 05:59:00', true],
    'one day, the day after' => [1, '2026-11-24 06:00:00', false],
    'five days, on the last one' => [5, '2026-11-27 17:00:00', true],
    'five days, after' => [5, '2026-11-30 17:00:00', false],
]);

it('never lets anyone undo what they may have asked for, not even the owner alone', function (): void {
    $request = paid();
    $this->carla->forceFill(['email' => 'ana@acme.test'])->save();

    expect(fn () => undoPayment($request))->toThrow(AuthorizationException::class);

    // The owner who asked, with nobody else approving as accounting, may decide it but never undo it.
    $this->carla->forceFill(['email' => 'carla@otra.test'])->save();
    $own = paid(['employee_id' => Employee::query()->where('email', $this->owner->email)->sole()->id]);
    expect(fn () => undoPayment($own, Decider::owner($this->owner->id)))->toThrow(AuthorizationException::class)
        ->and(ExpenseReversal::query()->count())->toBe(0);
});

it('lets nobody of another company undo it', function (): void {
    $request = paid();

    workIn(Tenant::factory()->create());

    expect(fn () => undoPayment($request))->toThrow(ModelNotFoundException::class);
});

it('takes no one without an account to undo', function (): void {
    expect(fn () => undoPayment(paid(), Decider::system()))->toThrow(AuthorizationException::class);
});

it('undoes a payment from the panel with its reason and says so', function (): void {
    $request = paid();

    $this->actingAs($this->carla)->post(route('tenant.expenses.requests.undo-paid', [$this->tenant, $request]), ['reason' => UNDO_REASON])
        ->assertRedirect(route('tenant.expenses.requests.show', [$this->tenant, $request]))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Pago deshecho.']);

    expect($request->refresh()->status)->toBe(RequestStatus::Approved);
    toldNobody();
});

it('tells the second accountant that the payment was already undone', function (): void {
    $request = paid();
    undoPayment($request);

    $this->actingAs($this->carla)->post(route('tenant.expenses.requests.undo-paid', [$this->tenant, $request]), ['reason' => UNDO_REASON])
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'Ya se resolvió.']);
});

it('asks for the reason of an undo, 5 to 500 characters', function (?string $reason, bool $taken): void {
    $request = paid();

    $response = $this->actingAs($this->carla)->post(route('tenant.expenses.requests.undo-paid', [$this->tenant, $request]), ['reason' => $reason]);

    $taken ? $response->assertSessionHasNoErrors() : $response->assertSessionHasErrors('reason');
    expect($request->refresh()->status)->toBe($taken ? RequestStatus::Approved : RequestStatus::Settled);
})->with([
    [null, false],
    ['abcd', false],
    ['abcde', true],
    [str_repeat('a', 500), true],
    [str_repeat('a', 501), false],
]);

it('keeps whoever does not approve as accounting from undoing, the manager included', function (TenantRole $role): void {
    $request = paid();

    $this->actingAs(memberOf($this->tenant, $role))->post(route('tenant.expenses.requests.undo-paid', [$this->tenant, $request]), ['reason' => UNDO_REASON])->assertForbidden();

    expect($request->refresh()->status)->toBe(RequestStatus::Settled);
})->with([TenantRole::Viewer, TenantRole::Hr]);

it('refuses the owner alone undoing what they asked for from the panel, before reading the reason', function (): void {
    $request = paid(['employee_id' => Employee::query()->where('email', $this->owner->email)->sole()->id]);
    $this->carla->forceFill(['email' => 'carla@otra.test'])->save();

    $this->actingAs($this->owner)->post(route('tenant.expenses.requests.undo-paid', [$this->tenant, $request]), ['reason' => ''])->assertForbidden();
});

it('answers a 404 to an undo of a request of another company', function (): void {
    workIn($other = Tenant::factory()->create());
    $foreign = ExpenseRequest::factory()->reimbursement()->status(RequestStatus::Settled)->create(['tenant_id' => $other->id]);
    workIn($this->tenant);

    $this->actingAs($this->carla)->post(route('tenant.expenses.requests.undo-paid', [$this->tenant, $foreign]), ['reason' => UNDO_REASON])->assertNotFound();
    expect($foreign->refresh()->status)->toBe(RequestStatus::Settled);
});

// The return of what was left over of an advance.

/** An advance of Ana: $5,000 given, $4,200 proven and accepted, the $800 left over returned on Friday 20 November. */
function returned(array $attributes = []): ExpenseRequest
{
    $advance = ExpenseRequest::factory()->status(RequestStatus::Settled)->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id, 'amount_cents' => 5_000_00, 'released_cents' => 5_000_00, 'returned_cents' => 800_00, 'settled_by' => SettledBy::Returned, 'settled_at' => '2026-11-20 18:00:00', ...$attributes]);
    ExpenseLine::factory()->actual()->create(['tenant_id' => test()->tenant->id, 'request_id' => $advance->id, 'amount_cents' => 4_200_00, 'status' => LineStatus::Accepted]);

    return $advance;
}

function undoReturn(ExpenseRequest $advance, ?Decider $by = null, string $reason = UNDO_REASON): ExpenseRequest
{
    return resolve(UndoReturn::class)->handle($advance->id, $by ?? Decider::accountant(test()->carla->id), $reason);
}

it('undoes a confirmed return: the advance waits for its $800 again, nothing returned yet', function (): void {
    $advance = returned(['step_started_on' => '2026-11-10', 'owner_alerted_at' => '2026-11-18 15:00:00']);

    undoReturn($advance);

    expect($advance->refresh()->only(['status', 'settled_at', 'settled_by', 'returned_cents', 'owner_alerted_at']))->toBe(['status' => RequestStatus::Approved, 'settled_at' => null, 'settled_by' => null, 'returned_cents' => null, 'owner_alerted_at' => null])
        ->and($advance->step_started_on->toDateString())->toBe('2026-11-23')
        ->and(ProofClosing::owed($advance))->toBe(800_00)
        ->and(ExpenseReversal::query()->sole()->only(['kind', 'reason']))->toBe(['kind' => ReversalKind::Return, 'reason' => UNDO_REASON])
        ->and(ExpenseReversal::query()->sole()->decided_at->toIso8601String())->toBe('2026-11-20T18:00:00+00:00')
        ->and(AuditEntry::query()->sole()->metadata)->toMatchArray(['kind' => 'return', 'by_owner' => false]);
    toldNobody();

    // It can be confirmed again, as before.
    resolve(ConfirmReturn::class)->handle($advance->id, Decider::accountant($this->carla->id));
    expect($advance->refresh()->only(['status', 'returned_cents', 'settled_by']))->toBe(['status' => RequestStatus::Settled, 'returned_cents' => 800_00, 'settled_by' => SettledBy::Returned]);
});

it('undoes a return once', function (): void {
    $advance = returned();
    undoReturn($advance);

    expect(fn () => undoReturn($advance))->toThrow(AlreadyDecided::class);
});

it('undoes only a return confirmed, never how else an advance was settled', function (Closure $advance): void {
    expect(fn () => undoReturn($advance()))->toThrow(ValidationException::class, 'Solo se deshace una devolución confirmada.')
        ->and(ExpenseReversal::query()->count())->toBe(0);
})->with([
    'proven to the cent' => [fn () => returned(['settled_by' => SettledBy::Proven, 'returned_cents' => null])],
    'resolved as overdue' => [fn () => returned(['settled_by' => SettledBy::Overdue, 'overdue_at' => '2026-11-19 06:50:00', 'overdue_resolution' => OverdueResolution::Returned])],
    'cancelled by the person' => [fn () => returned(['settled_by' => SettledBy::Cancelled, 'returned_cents' => 0])],
    'a reimbursement paid' => [fn () => paid()],
]);

it('undoes a return within the term of the company only', function (): void {
    undoDays(1);
    $this->travelTo('2026-11-24 06:00:00');

    expect(fn () => undoReturn(returned()))->toThrow(ValidationException::class, 'Ya pasó el plazo para deshacer esta decisión.');
});

it('never lets an accountant undo the return of what they asked for themself', function (): void {
    $advance = returned();
    $this->carla->forceFill(['email' => 'ana@acme.test'])->save();

    expect(fn () => undoReturn($advance))->toThrow(AuthorizationException::class);
});

it('undoes a return from the panel with its reason and says so, and never as the manager', function (): void {
    $advance = returned();

    $this->actingAs(memberOf($this->tenant, TenantRole::Hr))->post(route('tenant.expenses.requests.undo-returned', [$this->tenant, $advance]), ['reason' => UNDO_REASON])->assertForbidden();
    $this->actingAs($this->carla)->post(route('tenant.expenses.requests.undo-returned', [$this->tenant, $advance]), ['reason' => 'abc'])->assertSessionHasErrors('reason');
    $this->post(route('tenant.expenses.requests.undo-returned', [$this->tenant, $advance]), ['reason' => UNDO_REASON])
        ->assertRedirect(route('tenant.expenses.requests.show', [$this->tenant, $advance]))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Devolución deshecha.']);

    expect($advance->refresh()->status)->toBe(RequestStatus::Approved);
    toldNobody();
});

// The review of a receipt.

/** A reimbursement of Ana in review: a hotel of $3,000 and a taxi of $350, reviewed on Friday 20 November as `$statuses`. */
function reviewed(RequestStatus $status = RequestStatus::InReview, LineStatus $hotel = LineStatus::Accepted, LineStatus $taxi = LineStatus::Pending, array $attributes = []): ExpenseRequest
{
    $request = ExpenseRequest::factory()->reimbursement()->status($status)->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id, 'amount_cents' => 3_350_00, 'step_started_on' => '2026-11-10', 'owner_alerted_at' => '2026-11-18 15:00:00', ...$attributes]);
    receipt($request, 'Hospedaje', 3_000_00, $hotel);
    receipt($request, 'Transporte', 350_00, $taxi);

    return $request;
}

function receipt(ExpenseRequest $request, string $description, int $cents, LineStatus $status, array $attributes = []): ExpenseLine
{
    return ExpenseLine::factory()->actual()->create([
        'tenant_id' => $request->tenant_id, 'request_id' => $request->id, 'description' => $description, 'amount_cents' => $cents, 'status' => $status,
        'rejection_reason' => $status === LineStatus::Rejected ? 'La foto no se lee.' : null,
        'reviewed_at' => $status === LineStatus::Pending ? null : '2026-11-20 18:00:00',
        ...$attributes,
    ]);
}

function hotelOf(ExpenseRequest $request): ExpenseLine
{
    return ExpenseLine::query()->where('request_id', $request->id)->where('description', 'Hospedaje')->sole();
}

function undoReceipt(ExpenseLine $line, ?Decider $by = null, string $reason = UNDO_REASON): ExpenseLine
{
    return resolve(UndoReceiptReview::class)->handle($line->id, $by ?? Decider::accountant(test()->carla->id), $reason);
}

it('undoes the review of a receipt, accepted or rejected: to be reviewed again, and the request stays in review', function (LineStatus $was): void {
    $request = reviewed(hotel: $was);
    $hotel = hotelOf($request);

    undoReceipt($hotel);

    expect($hotel->refresh()->only(['status', 'accepted_cents', 'rejection_reason', 'reviewed_at']))->toBe(['status' => LineStatus::Pending, 'accepted_cents' => null, 'rejection_reason' => null, 'reviewed_at' => null])
        ->and($request->refresh()->status)->toBe(RequestStatus::InReview)
        // Still in review: it waits as it did.
        ->and($request->step_started_on->toDateString())->toBe('2026-11-10')
        ->and($request->owner_alerted_at)->not->toBeNull();
    $reversal = ExpenseReversal::query()->sole();
    expect($reversal->only(['kind', 'line_id', 'line_status', 'reason']))->toBe(['kind' => ReversalKind::Receipt, 'line_id' => $hotel->id, 'line_status' => $was, 'reason' => UNDO_REASON])
        ->and($reversal->decided_at->toIso8601String())->toBe('2026-11-20T18:00:00+00:00')
        ->and(AuditEntry::query()->sole()->metadata)->toEqual(['employee_id' => $this->ana->id, 'kind' => 'receipt', 'reversal_id' => $reversal->id, 'line_id' => $hotel->id, 'by_owner' => false]);
    toldNobody();
})->with([LineStatus::Accepted, LineStatus::Rejected]);

it('undoes a receipt accepted up to its cap: what was recognized is forgotten', function (): void {
    $request = reviewed();
    $hotel = hotelOf($request);
    $hotel->forceFill(['accepted_cents' => 2_000_00])->save();

    undoReceipt($hotel);

    expect($hotel->refresh()->accepted_cents)->toBeNull();
});

it('takes a reimbursement ready to be paid back to review, waiting from today, and closes nothing on its own', function (): void {
    $request = reviewed(RequestStatus::Approved, taxi: LineStatus::Accepted);

    undoReceipt(hotelOf($request));

    expect($request->refresh()->only(['status', 'owner_alerted_at']))->toBe(['status' => RequestStatus::InReview, 'owner_alerted_at' => null])
        ->and($request->step_started_on->toDateString())->toBe('2026-11-23');

    // Accepted again, it is ready to be paid again, as any review.
    resolve(ReviewLine::class)->handle(hotelOf($request)->id, true, Decider::accountant($this->carla->id), null);
    expect($request->refresh()->status)->toBe(RequestStatus::Approved);
});

/** An advance of Ana: $4,200 given, proven with a hotel of $3,000 and a taxi of `$taxi`, both accepted on Friday 20. */
function advanceProven(RequestStatus $status, int $taxi, array $attributes = []): ExpenseRequest
{
    $advance = ExpenseRequest::factory()->status($status)->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id, 'amount_cents' => 4_200_00, 'released_cents' => 4_200_00, 'settled_at' => $status === RequestStatus::Settled ? '2026-11-20 18:00:00' : null, ...$attributes]);
    receipt($advance, 'Hospedaje', 3_000_00, LineStatus::Accepted);
    receipt($advance, 'Transporte', $taxi, LineStatus::Accepted);

    return $advance;
}

it('takes an advance waiting for its return back to review', function (): void {
    $advance = advanceProven(RequestStatus::Approved, 350_00);

    undoReceipt(hotelOf($advance));

    expect($advance->refresh()->status)->toBe(RequestStatus::InReview);
});

it('reopens an advance proven to the cent, with nothing returned nor missing', function (): void {
    $advance = advanceProven(RequestStatus::Settled, 1_200_00, ['settled_by' => SettledBy::Proven]);

    undoReceipt(hotelOf($advance));

    expect($advance->refresh()->only(['status', 'settled_at', 'settled_by', 'returned_cents']))->toBe(['status' => RequestStatus::InReview, 'settled_at' => null, 'settled_by' => null, 'returned_cents' => null])
        ->and($advance->step_started_on->toDateString())->toBe('2026-11-23');
    toldNobody();
});

it('undoes no receipt of a request paid or closed: what closed it is undone first, if it can be', function (Closure $request, string $message): void {
    $request = $request();

    expect(fn () => undoReceipt(hotelOf($request)))->toThrow(ValidationException::class, $message)
        ->and(hotelOf($request)->status)->toBe(LineStatus::Accepted)
        ->and(ExpenseReversal::query()->count())->toBe(0);
})->with([
    'a reimbursement paid' => [fn () => reviewed(RequestStatus::Settled, taxi: LineStatus::Accepted, attributes: ['settled_at' => '2026-11-20 18:00:00']), 'Primero deshaz el pago del reembolso.'],
    'an advance returned' => [fn () => advanceProven(RequestStatus::Settled, 350_00, ['settled_by' => SettledBy::Returned, 'returned_cents' => 850_00]), 'Primero deshaz la devolución del anticipo.'],
    'an advance resolved as overdue' => [fn () => advanceProven(RequestStatus::Settled, 350_00, ['settled_by' => SettledBy::Overdue, 'overdue_at' => '2026-11-19 06:50:00', 'overdue_resolution' => OverdueResolution::Payroll]), 'Este anticipo ya se cerró'],
    'an advance cancelled by the person' => [fn () => advanceProven(RequestStatus::Settled, 1_200_00, ['settled_by' => SettledBy::Cancelled, 'returned_cents' => 0]), 'Este anticipo ya se cerró'],
    'an advance with a reimbursement of what was missing' => [function () {
        $advance = advanceProven(RequestStatus::Settled, 1_500_00, ['settled_by' => SettledBy::Proven]);
        ExpenseRequest::factory()->reimbursement()->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id, 'parent_request_id' => $advance->id, 'amount_cents' => 300_00]);

        return $advance;
    }, 'Este anticipo ya se cerró'],
    'an advance the person cancelled still owing' => [function () {
        $advance = advanceProven(RequestStatus::Approved, 350_00);
        receipt($advance, 'Comida', 200_00, LineStatus::Rejected, ['voided_at' => '2026-11-21 18:00:00']);

        return $advance;
    }, 'Este anticipo ya se cerró'],
]);

it('undoes only a receipt decided, once: replaced by the person, or undone first, it is told so', function (): void {
    $request = reviewed(hotel: LineStatus::Rejected);
    $hotel = hotelOf($request);
    undoReceipt($hotel);

    expect(fn () => undoReceipt($hotel))->toThrow(AlreadyDecided::class)
        ->and(fn () => undoReceipt(ExpenseLine::query()->where('description', 'Transporte')->sole()))->toThrow(AlreadyDecided::class)
        ->and(ExpenseReversal::query()->count())->toBe(1);
});

it('undoes no review it cannot tell the day of: one decided before it was kept', function (): void {
    $request = reviewed();
    $hotel = hotelOf($request);
    $hotel->forceFill(['reviewed_at' => null])->save();

    expect(fn () => undoReceipt($hotel))->toThrow(AlreadyDecided::class);
});

it('undoes no receipt of a request still with the person, nor of one rejected whole', function (): void {
    $released = advanceProven(RequestStatus::Released, 350_00);
    $rejected = reviewed(RequestStatus::Rejected);

    expect(fn () => undoReceipt(hotelOf($released)))->toThrow(AlreadyDecided::class)
        ->and(fn () => undoReceipt(hotelOf($rejected)))->toThrow(AlreadyDecided::class);
});

it('undoes no line of what was asked for ahead: only a receipt of what was spent', function (): void {
    $request = reviewed();
    $estimate = ExpenseLine::factory()->create(['tenant_id' => $this->tenant->id, 'request_id' => $request->id, 'status' => LineStatus::Accepted]);

    expect(fn () => undoReceipt($estimate))->toThrow(ModelNotFoundException::class);
});

it('undoes the review of a receipt within the term only, counted from when it was reviewed', function (): void {
    undoDays(1);
    $request = reviewed();
    hotelOf($request)->forceFill(['reviewed_at' => '2026-11-23 15:00:00'])->save();
    receipt($request, 'Comida', 200_00, LineStatus::Accepted);
    $this->travelTo('2026-11-24 17:00:00');

    undoReceipt(hotelOf($request));
    expect(fn () => undoReceipt(ExpenseLine::query()->where('description', 'Comida')->sole()))->toThrow(ValidationException::class, 'Ya pasó el plazo para deshacer esta decisión.');
});

it('never lets an accountant undo the review of a receipt of their own', function (): void {
    $request = reviewed();
    $this->carla->forceFill(['email' => 'ana@acme.test'])->save();

    expect(fn () => undoReceipt(hotelOf($request)))->toThrow(AuthorizationException::class);
});

it('lets nobody of another company undo the review of a receipt', function (): void {
    $hotel = hotelOf(reviewed());

    workIn(Tenant::factory()->create());

    expect(fn () => undoReceipt($hotel))->toThrow(ModelNotFoundException::class);
});

it('undoes the review of a receipt from the panel and says so, never of another request, nor as the manager', function (): void {
    $request = reviewed();
    $other = reviewed();

    $this->actingAs(memberOf($this->tenant, TenantRole::Viewer))->post(route('tenant.expenses.lines.undo', [$this->tenant, $request, hotelOf($request)]), ['reason' => UNDO_REASON])->assertForbidden();
    $this->actingAs($this->carla)->post(route('tenant.expenses.lines.undo', [$this->tenant, $request, hotelOf($other)]), ['reason' => UNDO_REASON])->assertNotFound();
    $this->post(route('tenant.expenses.lines.undo', [$this->tenant, $request, hotelOf($request)]), ['reason' => ''])->assertSessionHasErrors('reason');
    $this->post(route('tenant.expenses.lines.undo', [$this->tenant, $request, hotelOf($request)]), ['reason' => UNDO_REASON])
        ->assertRedirect(route('tenant.expenses.requests.show', [$this->tenant, $request]))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Revisión deshecha: el comprobante vuelve a «Por revisar».']);

    expect(hotelOf($request)->status)->toBe(LineStatus::Pending)
        ->and(hotelOf($other)->status)->toBe(LineStatus::Accepted);
    toldNobody();
});

// The release of an advance.

/** An advance of Ana of $4,200 approved by her manager and released by accounting on Friday 20 November. */
function advanceReleased(array $attributes = []): ExpenseRequest
{
    $advance = ExpenseRequest::factory()->status(RequestStatus::Released)->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id, 'released_at' => '2026-11-20 18:00:00', 'proof_due_on' => '2026-12-07', 'proof_reminded_at' => '2026-12-02 15:00:00', 'step_started_on' => '2026-11-10', ...$attributes]);
    ExpenseApproval::factory()->create(['tenant_id' => test()->tenant->id, 'request_id' => $advance->id, 'decided_at' => '2026-11-18 18:00:00']);
    accountingDecided($advance, ApprovalDecision::Approved, '2026-11-20 18:00:00');

    return $advance;
}

function accountingDecided(ExpenseRequest $request, ApprovalDecision $decision, string $at): ExpenseApproval
{
    return ExpenseApproval::factory()->create([
        'tenant_id' => $request->tenant_id, 'request_id' => $request->id, 'level' => null, 'approver_employee_id' => null, 'decided_by_employee_id' => null,
        'decided_by_user_id' => test()->carla->id, 'decision' => $decision, 'reason' => $decision === ApprovalDecision::Rejected ? 'Sin presupuesto este mes.' : null, 'decided_at' => $at,
    ]);
}

function undoRelease(ExpenseRequest $advance, ?Decider $by = null, string $reason = UNDO_REASON): ExpenseRequest
{
    return resolve(UndoRelease::class)->handle($advance->id, $by ?? Decider::accountant(test()->carla->id), $reason);
}

it('undoes the release of an advance: it waits for accounting again, nothing given, and its approval no longer counts', function (): void {
    $advance = advanceReleased();
    $approval = ExpenseApproval::query()->whereNull('level')->sole();

    undoRelease($advance);

    expect($advance->refresh()->only(['status', 'released_cents', 'released_at', 'proof_due_on', 'proof_reminded_at', 'owner_alerted_at']))
        ->toBe(['status' => RequestStatus::AwaitingAccounting, 'released_cents' => null, 'released_at' => null, 'proof_due_on' => null, 'proof_reminded_at' => null, 'owner_alerted_at' => null])
        ->and($advance->step_started_on->toDateString())->toBe('2026-11-23')
        ->and(ExpenseReversal::query()->sole()->only(['kind', 'approval_id', 'line_id']))->toBe(['kind' => ReversalKind::Release, 'approval_id' => $approval->id, 'line_id' => null])
        ->and(ExpenseReversal::query()->sole()->decided_at->toIso8601String())->toBe('2026-11-20T18:00:00+00:00')
        ->and(AuditEntry::query()->sole()->metadata)->toMatchArray(['kind' => 'release']);
    toldNobody();

    // Released again, it is a new decision, which can be undone in its turn.
    resolve(ReleaseAdvance::class)->handle($advance->id, Decider::accountant($this->carla->id), 3_000_00);
    expect($advance->refresh()->released_cents)->toBe(3_000_00);
    undoRelease($advance);
    expect(ExpenseReversal::query()->count())->toBe(2)
        ->and(ExpenseReversal::query()->pluck('approval_id')->sort()->values()->all())->toBe(ExpenseApproval::query()->whereNull('level')->pluck('id')->sort()->values()->all());
});

it('undoes the latest release that still counts, by when it was decided, never a rejection nor a manager\'s', function (): void {
    $advance = advanceReleased();
    $latest = ExpenseApproval::query()->whereNull('level')->sole();
    // A later release already undone, and a later rejection: neither is the release that counts.
    $undone = accountingDecided($advance, ApprovalDecision::Approved, '2026-11-21 18:00:00');
    ExpenseReversal::factory()->create(['tenant_id' => $this->tenant->id, 'request_id' => $advance->id, 'kind' => ReversalKind::Release, 'approval_id' => $undone->id]);
    accountingDecided($advance, ApprovalDecision::Rejected, '2026-11-22 18:00:00');
    ExpenseApproval::factory()->create(['tenant_id' => $this->tenant->id, 'request_id' => $advance->id, 'level' => 2, 'decided_at' => '2026-11-23 15:00:00']);

    undoRelease($advance);

    expect(ExpenseReversal::query()->where('approval_id', '<>', $undone->id)->sole()->approval_id)->toBe($latest->id);
});

it('undoes a release only while nothing else happened after it', function (Closure $advance, string $error): void {
    $advance = $advance();

    expect(fn () => undoRelease($advance))->toThrow($error)
        ->and(ExpenseReversal::query()->count())->toBe(0)
        ->and($advance->refresh()->released_cents)->not->toBeNull();
})->with([
    'an expense proven' => [function () {
        $advance = advanceReleased();
        receipt($advance, 'Hospedaje', 1_000_00, LineStatus::Pending);

        return $advance;
    }, ValidationException::class],
    'overdue' => [fn () => advanceReleased(['overdue_at' => '2026-12-08 06:50:00']), ValidationException::class],
    'its proof sent' => [fn () => advanceReleased(['status' => RequestStatus::InReview]), AlreadyDecided::class],
]);

it('keeps what was asked for ahead when it undoes a release', function (): void {
    $advance = advanceReleased();
    $estimate = ExpenseLine::factory()->create(['tenant_id' => $this->tenant->id, 'request_id' => $advance->id]);

    undoRelease($advance);

    expect($estimate->refresh()->status)->toBe(LineStatus::Pending);
});

it('undoes a release once, and of an advance released only', function (): void {
    $advance = advanceReleased();
    undoRelease($advance);

    expect(fn () => undoRelease($advance))->toThrow(AlreadyDecided::class)
        ->and(ExpenseReversal::query()->count())->toBe(1);
});

it('undoes no release it cannot find the approval of', function (): void {
    $advance = advanceReleased();
    ExpenseApproval::query()->whereNull('level')->delete();

    expect(fn () => undoRelease($advance))->toThrow(AlreadyDecided::class);
});

it('undoes a release within the term only', function (): void {
    undoDays(1);
    $this->travelTo('2026-11-24 06:00:00');

    expect(fn () => undoRelease(advanceReleased()))->toThrow(ValidationException::class, 'Ya pasó el plazo para deshacer esta decisión.');
});

it('never lets an accountant undo the release of their own advance', function (): void {
    $advance = advanceReleased();
    $this->carla->forceFill(['email' => 'ana@acme.test'])->save();

    expect(fn () => undoRelease($advance))->toThrow(AuthorizationException::class);
});

it('undoes a release from the panel and says so, never as the manager', function (): void {
    $advance = advanceReleased();

    $this->actingAs(memberOf($this->tenant, TenantRole::Hr))->post(route('tenant.expenses.requests.undo-release', [$this->tenant, $advance]), ['reason' => UNDO_REASON])->assertForbidden();
    $this->actingAs($this->carla)->post(route('tenant.expenses.requests.undo-release', [$this->tenant, $advance]), ['reason' => str_repeat('a', 501)])->assertSessionHasErrors('reason');
    $this->post(route('tenant.expenses.requests.undo-release', [$this->tenant, $advance]), ['reason' => UNDO_REASON])
        ->assertRedirect(route('tenant.expenses.requests.show', [$this->tenant, $advance]))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Entrega deshecha: el anticipo vuelve a contabilidad.']);

    expect($advance->refresh()->status)->toBe(RequestStatus::AwaitingAccounting);
    toldNobody();
});

// The rejection of a whole advance.

/** An advance of Ana of $4,200, approved by her manager and rejected by accounting on Friday 20 November. */
function rejectedAdvance(array $attributes = []): ExpenseRequest
{
    $advance = ExpenseRequest::factory()->status(RequestStatus::Rejected)->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id, 'step_started_on' => '2026-11-10', 'owner_alerted_at' => '2026-11-18 15:00:00', ...$attributes]);
    ExpenseApproval::factory()->create(['tenant_id' => test()->tenant->id, 'request_id' => $advance->id, 'decided_at' => '2026-11-18 18:00:00']);
    accountingDecided($advance, ApprovalDecision::Rejected, '2026-11-20 18:00:00');
    ExpenseLine::factory()->create(['tenant_id' => test()->tenant->id, 'request_id' => $advance->id, 'voided_at' => '2026-11-20 18:00:00']);

    return $advance;
}

function undoRejection(ExpenseRequest $advance, ?Decider $by = null, string $reason = UNDO_REASON): ExpenseRequest
{
    return resolve(UndoRejection::class)->handle($advance->id, $by ?? Decider::accountant(test()->carla->id), $reason);
}

it('undoes the rejection of an advance: it waits for accounting again, with what was asked for ahead back in it', function (): void {
    $advance = rejectedAdvance();
    $rejection = ExpenseApproval::query()->where('decision', ApprovalDecision::Rejected)->sole();
    $proof = receipt($advance, 'Hospedaje', 1_000_00, LineStatus::Pending, ['voided_at' => '2026-11-20 18:00:00']);

    undoRejection($advance);

    expect($advance->refresh()->only(['status', 'owner_alerted_at']))->toBe(['status' => RequestStatus::AwaitingAccounting, 'owner_alerted_at' => null])
        ->and($advance->step_started_on->toDateString())->toBe('2026-11-23')
        ->and(ExpenseLine::query()->where('request_id', $advance->id)->where('phase', 'estimate')->sole()->voided_at)->toBeNull()
        // A receipt keeps its invoice free: it stays voided.
        ->and($proof->refresh()->voided_at)->not->toBeNull()
        ->and(ExpenseReversal::query()->sole()->only(['kind', 'approval_id']))->toBe(['kind' => ReversalKind::Rejection, 'approval_id' => $rejection->id])
        ->and(ExpenseReversal::query()->sole()->decided_at->toIso8601String())->toBe('2026-11-20T18:00:00+00:00')
        ->and(AuditEntry::query()->sole()->metadata)->toMatchArray(['kind' => 'rejection']);
    toldNobody();
});

it('never undoes the rejection of a manager', function (): void {
    $advance = ExpenseRequest::factory()->status(RequestStatus::Rejected)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    ExpenseApproval::factory()->create(['tenant_id' => $this->tenant->id, 'request_id' => $advance->id, 'decision' => ApprovalDecision::Rejected, 'reason' => 'No hay viaje.']);

    expect(fn () => undoRejection($advance))->toThrow(ValidationException::class, 'Solo se deshace un rechazo de contabilidad.')
        ->and($advance->refresh()->status)->toBe(RequestStatus::Rejected);
});

it('undoes a rejection only while the person has no other open advance where the company blocks it', function (bool $blocks, bool $undone): void {
    ExpenseSetting::factory()->create(['tenant_id' => $this->tenant->id, 'block_open_advances' => $blocks]);
    $advance = rejectedAdvance();
    ExpenseRequest::factory()->status(RequestStatus::Released)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);

    $undo = fn () => undoRejection($advance);

    $undone ? $undo() : expect($undo)->toThrow(ValidationException::class, 'La persona ya tiene otro anticipo abierto');
    expect($advance->refresh()->status)->toBe($undone ? RequestStatus::AwaitingAccounting : RequestStatus::Rejected);
})->with([
    'blocked' => [true, false],
    'not blocked' => [false, true],
]);

it('undoes a rejection once, and only of a request rejected', function (): void {
    $advance = rejectedAdvance();
    undoRejection($advance);

    expect(fn () => undoRejection($advance))->toThrow(AlreadyDecided::class)
        ->and(fn () => undoRejection(advanceReleased()))->toThrow(AlreadyDecided::class)
        ->and(ExpenseReversal::query()->count())->toBe(1);
});

it('undoes a rejection within the term only', function (): void {
    undoDays(1);
    $this->travelTo('2026-11-24 06:00:00');

    expect(fn () => undoRejection(rejectedAdvance()))->toThrow(ValidationException::class, 'Ya pasó el plazo para deshacer esta decisión.');
});

it('never lets an accountant undo the rejection of their own advance', function (): void {
    $advance = rejectedAdvance();
    $this->carla->forceFill(['email' => 'ana@acme.test'])->save();

    expect(fn () => undoRejection($advance))->toThrow(AuthorizationException::class);
});

it('undoes a rejection from the panel and says so, never as the manager', function (): void {
    $advance = rejectedAdvance();

    $this->actingAs(memberOf($this->tenant, TenantRole::Viewer))->post(route('tenant.expenses.requests.undo-reject', [$this->tenant, $advance]), ['reason' => UNDO_REASON])->assertForbidden();
    $this->actingAs($this->carla)->post(route('tenant.expenses.requests.undo-reject', [$this->tenant, $advance]), [])->assertSessionHasErrors('reason');
    $this->post(route('tenant.expenses.requests.undo-reject', [$this->tenant, $advance]), ['reason' => UNDO_REASON])
        ->assertRedirect(route('tenant.expenses.requests.show', [$this->tenant, $advance]))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Rechazo deshecho: el anticipo vuelve a contabilidad.']);

    expect($advance->refresh()->status)->toBe(RequestStatus::AwaitingAccounting);
    toldNobody();
});

// What the panel shows of it: to accounting alone, what can still be undone and until when, and what was undone.

it('offers accounting to undo a decision on the whole request, until the last day of the term', function (Closure $request, ?int $days, ?array $undo): void {
    undoDays($days);
    $request = $request();

    $this->actingAs($this->carla)->get(route('tenant.expenses.requests.show', [$this->tenant, $request]))
        ->assertInertia(fn (Assert $page) => $page->where('undo', $undo));
})->with([
    'a payment, without a limit' => [fn () => paid(), null, ['kind' => 'payment', 'until' => null]],
    // Friday 20 → five business days: Friday 27.
    'a payment, within five days' => [fn () => paid(), 5, ['kind' => 'payment', 'until' => '2026-11-27']],
    'a return' => [fn () => returned(), null, ['kind' => 'return', 'until' => null]],
    'a release' => [fn () => advanceReleased(), 1, ['kind' => 'release', 'until' => '2026-11-23']],
    'a rejection' => [fn () => rejectedAdvance(), null, ['kind' => 'rejection', 'until' => null]],
    'a payment past its term' => [fn () => paid(['settled_at' => '2026-11-18 18:00:00']), 1, null],
    'an advance proven to the cent: its receipts, one by one' => [fn () => advanceProven(RequestStatus::Settled, 1_200_00, ['settled_by' => SettledBy::Proven]), null, null],
    'a release proven since' => [function () {
        $advance = advanceReleased();
        receipt($advance, 'Hospedaje', 1_000_00, LineStatus::Pending);

        return $advance;
    }, null, null],
    'a release overdue' => [fn () => advanceReleased(['overdue_at' => '2026-12-08 06:50:00']), null, null],
    'a rejection of a manager' => [function () {
        $advance = ExpenseRequest::factory()->status(RequestStatus::Rejected)->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id]);
        ExpenseApproval::factory()->create(['tenant_id' => test()->tenant->id, 'request_id' => $advance->id, 'decision' => ApprovalDecision::Rejected, 'reason' => 'No hay viaje.']);

        return $advance;
    }, null, null],
    'a rejection, the person with another open advance where that is blocked' => [function () {
        ExpenseSetting::query()->update(['block_open_advances' => true]);
        ExpenseRequest::factory()->status(RequestStatus::Released)->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id]);

        return rejectedAdvance();
    }, null, null],
    'still with accounting' => [fn () => ExpenseRequest::factory()->status(RequestStatus::AwaitingAccounting)->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id]), null, null],
]);

it('offers accounting to undo the review of each receipt decided, until when, while the request is open', function (): void {
    undoDays(2);
    $request = reviewed(hotel: LineStatus::Rejected);
    $request->forceFill(['status' => RequestStatus::InReview])->save();
    receipt($request, 'Comida', 200_00, LineStatus::Accepted, ['reviewed_at' => '2026-11-17 18:00:00']);
    receipt($request, 'Casetas', 100_00, LineStatus::Accepted, ['reviewed_at' => null]);

    $this->actingAs($this->carla)->get(route('tenant.expenses.requests.show', [$this->tenant, $request]))
        ->assertInertia(fn (Assert $page) => $page
            // Hotel: rejected on Friday 20, two business days: Tuesday 24.
            ->where('lines.0.undo', ['until' => '2026-11-24'])
            // Taxi: still to review.
            ->where('lines.1.undo', null)
            // Meals: accepted on Tuesday 17, the term ran out on Thursday 19.
            ->where('lines.2.undo', null)
            // Tolls: reviewed before it was kept when.
            ->where('lines.3.undo', null));

    // Paid, its receipts wait for the payment to be undone.
    $paid = reviewed(RequestStatus::Settled, taxi: LineStatus::Accepted, attributes: ['settled_at' => '2026-11-20 18:00:00']);
    $this->get(route('tenant.expenses.requests.show', [$this->tenant, $paid]))
        ->assertInertia(fn (Assert $page) => $page->where('lines.0.undo', null)->where('undo.kind', 'payment'));
});

it('offers the review of receipts to undo without a limit, and those of an advance proven to the cent', function (): void {
    $advance = advanceProven(RequestStatus::Settled, 1_200_00, ['settled_by' => SettledBy::Proven]);

    $this->actingAs($this->carla)->get(route('tenant.expenses.requests.show', [$this->tenant, $advance]))
        ->assertInertia(fn (Assert $page) => $page->where('lines.0.undo', ['until' => null])->where('lines.1.undo', ['until' => null]));
});

it('shows accounting what was undone, oldest first, with who, when and why, and the approval undone as such', function (): void {
    $advance = advanceReleased();
    $approval = ExpenseApproval::query()->whereNull('level')->sole();
    undoRelease($advance);
    $this->travelTo('2026-11-23 18:30:00');
    $reimbursement = reviewed(hotel: LineStatus::Rejected);
    undoReceipt(hotelOf($reimbursement), reason: 'Sí se lee la foto.');

    $this->actingAs($this->carla)->get(route('tenant.expenses.requests.show', [$this->tenant, $advance]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('reversals', [[
                'id' => ExpenseReversal::query()->where('kind', 'release')->sole()->id, 'kind' => 'release', 'what' => 'Entrega del anticipo', 'who' => $this->carla->name,
                'decidedOn' => '2026-11-20', 'undoneAt' => '2026-11-23T11:00:00-06:00', 'reason' => UNDO_REASON,
            ]])
            ->where('approvals.1.id', $approval->id)
            ->where('approvals.1.undone', true)
            ->where('approvals.0.undone', false));
    $this->get(route('tenant.expenses.requests.show', [$this->tenant, $reimbursement]))
        ->assertInertia(fn (Assert $page) => $page->where('reversals.0.what', 'Rechazo del comprobante de '.ExpenseCategory::query()->findOrFail(hotelOf($reimbursement)->category_id)->name)->where('reversals.0.undoneAt', '2026-11-23T12:30:00-06:00'));
});

it('names the acceptance of a receipt undone', function (): void {
    $request = reviewed();
    undoReceipt(hotelOf($request));

    $this->actingAs($this->carla)->get(route('tenant.expenses.requests.show', [$this->tenant, $request]))
        ->assertInertia(fn (Assert $page) => $page->where('reversals.0.what', 'Aceptación del comprobante de '.ExpenseCategory::query()->findOrFail(hotelOf($request)->category_id)->name));
});

it('shows nothing of it to whoever does not approve as accounting, nor to accounting on what it asked for: the approval undone is left out', function (Closure $who): void {
    $advance = advanceReleased();
    undoRelease($advance);
    resolve(ReleaseAdvance::class)->handle($advance->id, Decider::accountant($this->carla->id), null);
    $user = $who();

    $this->actingAs($user)->get(route('tenant.expenses.requests.show', [$this->tenant, $advance]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('undo', null)
            ->where('reversals', [])
            ->has('approvals', 2)
            ->where('approvals.1.undone', false));
})->with([
    'a viewer' => [fn () => memberOf(test()->tenant, TenantRole::Viewer)],
    'the person, of accounting' => [function () {
        test()->carla->forceFill(['email' => 'ana@acme.test'])->save();

        return test()->carla;
    }],
    'the owner alone, who asked' => [function () {
        Employee::query()->where('email', test()->owner->email)->delete();
        test()->ana->forceFill(['email' => test()->owner->email])->save();
        test()->carla->forceFill(['email' => 'carla@otra.test'])->save();

        return test()->owner;
    }],
]);
