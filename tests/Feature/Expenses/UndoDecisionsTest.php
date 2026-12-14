<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Expenses\Actions\UndoPayment;
use App\Modules\Expenses\Data\Decider;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Enums\ReversalKind;
use App\Modules\Expenses\Enums\SettledBy;
use App\Modules\Expenses\Exceptions\AlreadyDecided;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Models\ExpenseReversal;
use App\Modules\Expenses\Models\ExpenseSetting;
use App\Modules\Expenses\Support\AccountingStep;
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

mutates(UndoPayment::class);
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
