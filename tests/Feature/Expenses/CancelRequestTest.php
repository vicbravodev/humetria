<?php

declare(strict_types=1);

use App\Modules\Expenses\Actions\CancelRequest;
use App\Modules\Expenses\Actions\ConfirmReturn;
use App\Modules\Expenses\Data\Decider;
use App\Modules\Expenses\Enums\LineStatus;
use App\Modules\Expenses\Enums\RequestKind;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Enums\SettledBy;
use App\Modules\Expenses\Exceptions\RequestRefused;
use App\Modules\Expenses\Jobs\ExpenseDecided;
use App\Modules\Expenses\Jobs\ExpenseToAccounting;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Support\CompanyExpenseOverview;
use App\Modules\Expenses\Support\ProofClosing;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

mutates(CancelRequest::class);

// The person cancels what they asked for (diseño §5.4): while it waits for a manager or for accounting, or once accounting
// rejected one of its receipts (a reimbursement of something the company does not recognize). Cancelling an advance whose
// money was given records that what was not proven is to be returned.

beforeEach(function (): void {
    workIn($this->tenant = Tenant::factory()->create());
    $this->travelTo('2026-11-20 18:00:00');
    Queue::fake();
    $this->ana = Employee::factory()->create(['tenant_id' => $this->tenant->id]);
});

/** @param  array<string, mixed>  $attributes */
function anaAsked(RequestStatus $status, bool $reimbursement = false, array $attributes = []): ExpenseRequest
{
    $factory = ExpenseRequest::factory();

    return ($reimbursement ? $factory->reimbursement() : $factory)->status($status)->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id, ...$attributes]);
}

function spentOn(ExpenseRequest $request, int $cents, LineStatus $status): ExpenseLine
{
    return ExpenseLine::factory()->actual()->create([
        'tenant_id' => $request->tenant_id, 'request_id' => $request->id, 'amount_cents' => $cents, 'status' => $status,
        'rejection_reason' => $status === LineStatus::Rejected ? 'No es de este viaje.' : null,
    ]);
}

function cancel(ExpenseRequest $request, ?string $employeeId = null): ExpenseRequest
{
    return resolve(CancelRequest::class)->handle($request->id, Decider::requester($employeeId ?? test()->ana->id));
}

function cancelRefusal(ExpenseRequest $request): ?string
{
    try {
        cancel($request);
    } catch (RequestRefused $refused) {
        return $refused->reason;
    }

    return null;
}

it('cancels what still waits for a manager or for accounting', function (RequestStatus $status): void {
    $request = cancel(anaAsked($status))->refresh();

    expect($request->status)->toBe(RequestStatus::Cancelled)
        ->and($request->cancelled_at?->toIso8601String())->toBe(now()->toIso8601String())
        ->and($request->returned_cents)->toBeNull();
})->with([RequestStatus::AwaitingManager, RequestStatus::AwaitingAccounting]);

it('cancels a reimbursement with a rejected receipt', function (): void {
    $request = anaAsked(RequestStatus::InReview, true);
    spentOn($request, 300_00, LineStatus::Accepted);
    spentOn($request, 3_000_00, LineStatus::Rejected);

    expect(cancel($request)->refresh()->status)->toBe(RequestStatus::Cancelled);
});

// Final ruling #8: a given advance that still owes money is not cancelled but left «Por devolver», so accounting confirms its
// return (ConfirmReturn) and it shows wherever what is to be returned shows.
it('leaves a given advance with a rejected receipt to be returned: what was not proven, never what was rejected', function (): void {
    $advance = anaAsked(RequestStatus::InReview, attributes: ['amount_cents' => 5_000_00, 'released_cents' => 5_000_00]);
    $accepted = spentOn($advance, 3_000_00, LineStatus::Accepted);
    $pending = spentOn($advance, 1_000_00, LineStatus::Pending);
    $rejected = spentOn($advance, 800_00, LineStatus::Rejected);

    $advance = cancel($advance)->refresh();

    expect($advance->only(['status', 'returned_cents', 'cancelled_at']))->toBe(['status' => RequestStatus::Approved, 'returned_cents' => null, 'cancelled_at' => null])
        ->and($advance->statusLabel())->toBe('Por devolver')
        ->and(ProofClosing::owed($advance))->toBe(2_000_00)
        // What was accepted still proves the advance; what the person gave up on frees its invoice.
        ->and($accepted->fresh()?->voided_at)->toBeNull()
        ->and($pending->fresh()?->voided_at)->not->toBeNull()
        ->and($rejected->fresh()?->voided_at)->not->toBeNull();

    resolve(ConfirmReturn::class)->handle($advance->id, Decider::accountant(accountantOf($this->tenant)->id));
    expect($advance->refresh()->only(['status', 'returned_cents']))->toBe(['status' => RequestStatus::Settled, 'returned_cents' => 2_000_00]);
});

it('tells accounting that a given advance cancelled waits for its return, and nobody when nothing is owed or no money was given', function (): void {
    $owing = anaAsked(RequestStatus::InReview, attributes: ['amount_cents' => 5_000_00, 'released_cents' => 5_000_00]);
    spentOn($owing, 800_00, LineStatus::Rejected);
    $carla = memberOf($this->tenant, TenantRole::Accounting);

    cancel($owing);
    cancel(anaAsked(RequestStatus::AwaitingAccounting));

    Queue::assertPushed(ExpenseToAccounting::class, 1);
    Queue::assertPushed(ExpenseToAccounting::class, fn (ExpenseToAccounting $job): bool => $job->requestId === $owing->id && $job->status === RequestStatus::Approved && $job->userId === $carla->id);
});

// A given advance proven to the cent is settled, not cancelled: what accounting accepted still proves it, keeps its invoice
// used and counts in «Comprobado»; only what the person gave up on frees its invoice.
it('settles a given advance with a rejected receipt when nothing is owed, keeping what was accepted', function (): void {
    Log::spy();
    $advance = anaAsked(RequestStatus::InReview, attributes: ['amount_cents' => 5_000_00, 'released_cents' => 5_000_00]);
    $accepted = ExpenseLine::factory()->invoiced('11111111-1111-4111-8111-111111111111')
        ->create(['tenant_id' => $advance->tenant_id, 'request_id' => $advance->id, 'amount_cents' => 5_000_00, 'status' => LineStatus::Accepted]);
    $rejected = ExpenseLine::factory()->invoiced('22222222-2222-4222-8222-222222222222')
        ->create(['tenant_id' => $advance->tenant_id, 'request_id' => $advance->id, 'amount_cents' => 800_00, 'status' => LineStatus::Rejected, 'rejection_reason' => 'No es de este viaje.']);

    $advance = cancel($advance)->refresh();

    // Settled as the person cancelled it, not as accounting closed it: never to be undone (C-29).
    expect($advance->only(['status', 'returned_cents', 'cancelled_at', 'settled_by']))->toBe(['status' => RequestStatus::Settled, 'returned_cents' => 0, 'cancelled_at' => null, 'settled_by' => SettledBy::Cancelled])
        ->and($advance->settled_at?->toIso8601String())->toBe(now()->toIso8601String())
        ->and($advance->statusLabel())->toBe('Liquidada')
        // The accepted invoice stays used, so no other request can prove with it; the rejected one is free again.
        ->and($accepted->fresh()?->voided_at)->toBeNull()
        ->and($rejected->fresh()?->voided_at)->not->toBeNull()
        ->and(ExpenseLine::query()->where('cfdi_uuid', $accepted->cfdi_uuid)->whereNull('voided_at')->exists())->toBeTrue()
        ->and(ExpenseLine::query()->where('cfdi_uuid', $rejected->cfdi_uuid)->whereNull('voided_at')->exists())->toBeFalse()
        ->and(resolve(CompanyExpenseOverview::class)->snapshot()->monthProvenCents)->toBe(5_000_00);

    Log::shouldHaveReceived('info')->with('expenses.request_cancelled', ['request_id' => $advance->id, 'employee_id' => $this->ana->id, 'status' => 'settled', 'returned_cents' => 0])->once();
});

// Cancelling never loses what the person proved: proven beyond what was given, it closes as accounting would, settled with
// the reimbursement of the difference, and the person is told as with any settled advance.
it('settles a given advance proven beyond what was given and opens the reimbursement of the difference', function (): void {
    $advance = anaAsked(RequestStatus::InReview, attributes: ['amount_cents' => 5_000_00, 'released_cents' => 5_000_00]);
    spentOn($advance, 6_000_00, LineStatus::Accepted);
    $rejected = spentOn($advance, 800_00, LineStatus::Rejected);

    $advance = cancel($advance)->refresh();
    $shortfall = ExpenseRequest::query()->where('parent_request_id', $advance->id)->sole();

    expect($advance->only(['status', 'cancelled_at', 'settled_by']))->toBe(['status' => RequestStatus::Settled, 'cancelled_at' => null, 'settled_by' => SettledBy::Cancelled])
        ->and($rejected->fresh()?->voided_at)->not->toBeNull()
        ->and($shortfall->only(['kind', 'amount_cents', 'employee_id']))->toBe(['kind' => RequestKind::Reimbursement, 'amount_cents' => 1_000_00, 'employee_id' => $this->ana->id]);
    Queue::assertPushed(ExpenseDecided::class, fn (ExpenseDecided $job): bool => $job->requestId === $advance->id && $job->status === RequestStatus::Settled);
});

it('cancels nothing without a rejected receipt once it left the managers and accounting', function (RequestStatus $status, bool $reimbursement): void {
    $request = anaAsked($status, $reimbursement);
    spentOn($request, 300_00, LineStatus::Accepted);

    expect(cancelRefusal($request))->toBe('not_cancellable')
        ->and($request->refresh()->status)->toBe($status);
})->with([
    'an approved reimbursement' => [RequestStatus::Approved, true],
    'a reimbursement in review' => [RequestStatus::InReview, true],
    'a given advance' => [RequestStatus::Released, false],
    'a settled advance' => [RequestStatus::Settled, false],
    'a rejected one' => [RequestStatus::Rejected, false],
    'a cancelled one' => [RequestStatus::Cancelled, false],
]);

it('cancels nothing of someone else, nor of another company', function (): void {
    $colleague = ExpenseRequest::factory()->create(['tenant_id' => $this->tenant->id]);

    expect(fn () => cancel($colleague))->toThrow(ModelNotFoundException::class);
    expect($colleague->refresh()->status)->toBe(RequestStatus::AwaitingManager);

    $mine = anaAsked(RequestStatus::AwaitingManager);
    workIn(Tenant::factory()->create());
    expect(fn () => cancel($mine))->toThrow(ModelNotFoundException::class);
});
