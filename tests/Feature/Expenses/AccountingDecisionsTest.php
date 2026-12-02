<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Expenses\Actions\ConfirmReturn;
use App\Modules\Expenses\Actions\MarkPaid;
use App\Modules\Expenses\Actions\RejectRequest;
use App\Modules\Expenses\Actions\ReleaseAdvance;
use App\Modules\Expenses\Actions\ResolveOverdue;
use App\Modules\Expenses\Actions\ReviewLine;
use App\Modules\Expenses\Enums\ApprovalDecision;
use App\Modules\Expenses\Enums\OverdueResolution;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Exceptions\AlreadyDecided;
use App\Modules\Expenses\Jobs\ExpenseDecided;
use App\Modules\Expenses\Models\ExpenseApproval;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Models\ExpenseSetting;
use App\Modules\Expenses\Support\AccountingStep;
use App\Modules\Expenses\Support\Decider;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

mutates(ReleaseAdvance::class, RejectRequest::class);
mutates(AccountingStep::class);

beforeEach(function (): void {
    workIn($this->tenant = Tenant::factory()->create());
    // Thursday 5 November 2026, noon in Mexico City.
    $this->travelTo('2026-11-05 18:00:00');
    Queue::fake();
    $this->ana = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Ana Solís', 'email' => 'ana@acme.test']);
    $this->carla = accountantOf($this->tenant);
    $this->owner = inRoster(ownerOf($this->tenant), $this->tenant);
});

/**
 * An advance of Ana of $4,200 for a trip from Monday 9 to Wednesday 11 November, approved by her managers.
 *
 * @param  array<string, mixed>  $attributes
 */
function toRelease(array $attributes = []): ExpenseRequest
{
    return ExpenseRequest::factory()->status(RequestStatus::AwaitingAccounting)->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id, ...$attributes]);
}

function release(ExpenseRequest $request, Decider $by, ?int $cents = null): ExpenseRequest
{
    return resolve(ReleaseAdvance::class)->handle($request->id, $by, $cents);
}

function rejectWhole(ExpenseRequest $request, Decider $by, ?string $reason = 'Sin presupuesto este mes.'): ExpenseRequest
{
    return resolve(RejectRequest::class)->handle($request->id, $by, $reason);
}

it('releases the whole advance, due to be proven ten business days after its last day, skipping the 16 of November', function (): void {
    $request = release(toRelease(), Decider::accountant($this->carla->id))->refresh();

    expect($request->only(['status', 'released_cents', 'approver_employee_id']))->toBe(['status' => RequestStatus::Released, 'released_cents' => 4_200_00, 'approver_employee_id' => null])
        ->and($request->released_at?->toIso8601String())->toBe(now()->toIso8601String())
        // Wednesday 11 → Thursday 12, Friday 13, (Monday 16 is a rest day), 17, 18, 19, 20, 23, 24, 25, Thursday 26.
        ->and($request->proof_due_on?->toDateString())->toBe('2026-11-26')
        ->and(ExpenseApproval::query()->sole()->only(['level', 'approver_employee_id', 'decided_by_employee_id', 'decided_by_user_id', 'decision', 'reason']))->toBe([
            'level' => null, 'approver_employee_id' => null, 'decided_by_employee_id' => null, 'decided_by_user_id' => $this->carla->id, 'decision' => ApprovalDecision::Approved, 'reason' => null,
        ]);
    Queue::assertPushed(ExpenseDecided::class, fn (ExpenseDecided $job): bool => $job->requestId === $request->id && $job->status === RequestStatus::Released);
});

it('releases less than was approved when accounting says so, and that is what is to be proven', function (): void {
    $request = release(toRelease(), Decider::accountant($this->carla->id), 3_000_00)->refresh();

    expect($request->only(['status', 'amount_cents', 'released_cents']))->toBe(['status' => RequestStatus::Released, 'amount_cents' => 4_200_00, 'released_cents' => 3_000_00]);
});

it('releases between one cent and all that was approved, never zero nor more', function (int $cents, bool $released): void {
    $request = toRelease();
    $attempt = fn () => release($request, Decider::accountant($this->carla->id), $cents);

    $released ? $attempt() : expect($attempt)->toThrow(ValidationException::class, "Entrega más de \$0.00\u{A0}MXN y no más de lo aprobado (\$4,200.00\u{A0}MXN).");
    expect($request->refresh()->released_cents)->toBe($released ? $cents : null)
        ->and(ExpenseApproval::query()->count())->toBe($released ? 1 : 0);
})->with([
    'one cent' => [1, true],
    'all of it' => [4_200_00, true],
    'zero' => [0, false],
    'one cent more' => [4_200_01, false],
]);

it('counts the term from the day it is released when that comes after its last day, in Mexico City', function (): void {
    $request = toRelease();
    // Thursday 19 November, 11 pm in Mexico City (Friday 20 in UTC), a week after the trip ended.
    $this->travelTo('2026-11-20 05:00:00');

    // Thursday 19 → 20, 23, 24, 25, 26, 27, 30, 1, 2, Thursday 3 December.
    expect(release($request, Decider::accountant($this->carla->id))->proof_due_on?->toDateString())->toBe('2026-12-03');
});

it('takes the term of the company to prove an advance', function (): void {
    ExpenseSetting::factory()->create(['tenant_id' => $this->tenant->id, 'proof_business_days' => 3]);

    expect(release(toRelease(), Decider::accountant($this->carla->id))->proof_due_on?->toDateString())->toBe('2026-11-17');
});

it('rejects a whole advance with its reason, which the person reads', function (): void {
    $request = rejectWhole(toRelease(), Decider::accountant($this->carla->id), '  Sin presupuesto este mes.  ')->refresh();

    expect($request->status)->toBe(RequestStatus::Rejected)
        ->and($request->released_at)->toBeNull()
        ->and(ExpenseApproval::query()->sole()->only(['decided_by_user_id', 'decision', 'reason']))->toBe(['decided_by_user_id' => $this->carla->id, 'decision' => ApprovalDecision::Rejected, 'reason' => 'Sin presupuesto este mes.']);
    Queue::assertPushed(ExpenseDecided::class, fn (ExpenseDecided $job): bool => $job->status === RequestStatus::Rejected);
});

it('voids the lines of an advance it rejects whole', function (): void {
    $request = toRelease();
    $line = ExpenseLine::factory()->create(['tenant_id' => $this->tenant->id, 'request_id' => $request->id]);

    rejectWhole($request, Decider::accountant($this->carla->id));

    expect($line->fresh()?->voided_at?->toIso8601String())->toBe(now()->toIso8601String());
});

it('asks for the reason of a rejection, 5 to 500 characters', function (?string $reason): void {
    $request = toRelease();

    expect(fn () => rejectWhole($request, Decider::accountant($this->carla->id), $reason))->toThrow(ValidationException::class);
    expect($request->refresh()->status)->toBe(RequestStatus::AwaitingAccounting);
})->with([
    'none' => [null],
    'four characters' => ['Nop.'],
    '501 characters' => [str_repeat('a', 501)],
]);

it('accounting_cannot_reject_a_whole_reimbursement: its receipts are rejected one by one, and it stays alive', function (): void {
    $request = ExpenseRequest::factory()->reimbursement()->status(RequestStatus::InReview)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);

    expect(fn () => rejectWhole($request, Decider::accountant($this->carla->id)))->toThrow(ValidationException::class, 'Un reembolso no se rechaza completo: rechaza sus comprobantes uno por uno.')
        ->and(fn () => release($request, Decider::accountant($this->carla->id)))->toThrow(ValidationException::class);
    expect($request->refresh()->status)->toBe(RequestStatus::InReview)
        ->and(ExpenseApproval::query()->count())->toBe(0);
});

it('lets one accountant decide: the second one is told it was answered', function (): void {
    $request = toRelease();
    $other = accountantOf($this->tenant);
    release($request, Decider::accountant($this->carla->id));

    expect(fn () => release($request, Decider::accountant($other->id)))->toThrow(AlreadyDecided::class)
        ->and(fn () => rejectWhole($request, Decider::accountant($other->id)))->toThrow(AlreadyDecided::class);
    expect(ExpenseApproval::query()->count())->toBe(1);
});

it('decides nothing still with the managers', function (): void {
    $request = ExpenseRequest::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);

    expect(fn () => release($request, Decider::accountant($this->carla->id)))->toThrow(AlreadyDecided::class);
});

it('never lets an accountant decide what they asked for themself; another accountant or the owner does', function (): void {
    $this->carla->forceFill(['email' => 'Ana@Acme.test'])->save();
    $request = toRelease();

    expect(fn () => release($request, Decider::accountant($this->carla->id)))->toThrow(AuthorizationException::class)
        ->and(fn () => rejectWhole($request, Decider::accountant($this->carla->id)))->toThrow(AuthorizationException::class);
    expect($request->refresh()->status)->toBe(RequestStatus::AwaitingAccounting);

    expect(release($request, Decider::accountant(accountantOf($this->tenant)->id))->status)->toBe(RequestStatus::Released);
});

// Money A4 (auditoría 2026-11-30): whoever decides at accounting is told apart from whoever asked only through the roster.
// Without an active person of the company with their email, they could be anyone, so they decide nothing (save the owner
// alone, final ruling #6). An email is one person per company (employees_tenant_email_unique).
it('lets no one decide at accounting whom the roster cannot tell apart from the person who asked', function (Closure $by): void {
    $request = toRelease();
    $by = $by();

    expect(fn () => release($request, $by))->toThrow(AuthorizationException::class)
        ->and(fn () => rejectWhole($request, $by))->toThrow(AuthorizationException::class)
        ->and(resolve(AccountingStep::class)->mayDecide($by->userId ?? 0, $request->employee_id))->toBeFalse();
    expect($request->refresh()->status)->toBe(RequestStatus::AwaitingAccounting);
})->with([
    'an accountant without a person of the company with their email' => [fn () => Decider::accountant(memberOf(test()->tenant, TenantRole::Accounting)->id)],
    'an accountant whose person was deactivated' => [function (): Decider {
        $user = accountantOf(test()->tenant);
        Employee::query()->where('email', $user->email)->update(['deactivated_at' => now()]);

        return Decider::accountant($user->id);
    }],
    'the person who asked, deactivated since, with an account of their email' => [function (): Decider {
        test()->ana->update(['deactivated_at' => now()]);
        $user = memberOf(test()->tenant, TenantRole::Accounting);
        $user->forceFill(['email' => 'ANA@acme.test'])->save();

        return Decider::accountant($user->id);
    }],
    'an accountant whose person is of another company' => [function (): Decider {
        $user = memberOf(test()->tenant, TenantRole::Accounting);
        Employee::factory()->create(['email' => $user->email]);

        return Decider::accountant($user->id);
    }],
    'the owner without a person of the company, while someone else approves as accounting' => [function (): Decider {
        Employee::query()->where('email', test()->owner->email)->delete();

        return Decider::owner(test()->owner->id);
    }],
]);

it('lets the owner alone decide at accounting with no person of the company: nobody else could', function (): void {
    DB::table('model_has_roles')->where('model_id', $this->carla->id)->delete();
    Employee::query()->where('email', $this->owner->email)->delete();

    expect(release(toRelease(), Decider::owner($this->owner->id))->status)->toBe(RequestStatus::Released);
});

it('lets the owner decide in place of an accountant the roster cannot tell apart, as if alone: somebody always can', function (): void {
    Employee::query()->where('email', $this->carla->email)->delete();
    Employee::query()->where('email', $this->owner->email)->delete();
    $request = toRelease();

    expect(fn () => release($request, Decider::accountant($this->carla->id)))->toThrow(AuthorizationException::class)
        ->and(release($request, Decider::owner($this->owner->id))->status)->toBe(RequestStatus::Released);
});

it('lets an accountant who was the manager of whoever asked decide at accounting too: it is not what they asked for', function (): void {
    $boss = Employee::query()->where('email', $this->carla->email)->sole();
    $request = toRelease();
    ExpenseApproval::factory()->create(['tenant_id' => $this->tenant->id, 'request_id' => $request->id, 'approver_employee_id' => $boss->id]);

    expect(release($request, Decider::accountant($this->carla->id))->status)->toBe(RequestStatus::Released);
});

it('tells an accountant the roster cannot tell apart why they cannot decide, and lists them nothing to approve', function (): void {
    $request = toRelease();
    $stranger = memberOf($this->tenant, TenantRole::Accounting);

    $this->actingAs($stranger)->get(route('tenant.expenses.requests.show', [$this->tenant, $request]))
        ->assertInertia(fn (Assert $page) => $page->where('canDecide', false)->where('ownRequest', false)->where('unlinked', true));
    $this->actingAs($this->carla)->get(route('tenant.expenses.requests.show', [$this->tenant, $request]))
        ->assertInertia(fn (Assert $page) => $page->where('canDecide', true)->where('unlinked', false));
    $this->actingAs($stranger)->post(route('tenant.expenses.requests.release', [$this->tenant, $request]))->assertForbidden();
});

it('keeps the owner deciding in place of accounting in the audit trail, never with the reason', function (bool $releases): void {
    $request = toRelease();

    $releases ? release($request, Decider::owner($this->owner->id)) : rejectWhole($request, Decider::owner($this->owner->id), 'Gasto personal, no de la empresa');

    $entry = AuditEntry::query()->sole();
    expect($entry->event)->toBe('expenses.decided_by_owner')
        ->and($entry->subject_id)->toBe($request->id)
        ->and($entry->metadata)->toEqual(['employee_id' => $this->ana->id, 'kind' => 'advance', 'amount_cents' => 4_200_00, ...($releases ? ['released_cents' => 4_200_00] : []), 'released' => $releases])
        ->and(json_encode($entry->metadata))->not->toContain('personal');
})->with(['released' => [true], 'rejected' => [false]]);

// Final ruling #6: the owner who asked, with nobody else approving as accounting, decides their own request at accounting,
// and the audit trail says it was their own. Anyone else never decides what they asked for.
it('lets the owner who asked decide their own request at accounting when nobody else approves as accounting', function (Closure $decide, string $status): void {
    DB::table('model_has_roles')->where('model_id', $this->carla->id)->delete();
    $this->owner->forceFill(['email' => 'ana@acme.test'])->save();
    $accountant = Decider::owner($this->owner->id);

    $request = $decide($accountant);

    expect($request->refresh()->status->value)->toBe($status)
        ->and(AuditEntry::query()->where('event', 'expenses.decided_by_owner')->sole()->metadata)->toMatchArray(['employee_id' => $this->ana->id, 'own' => true]);
})->with([
    'releases it' => [fn (Decider $by) => release(toRelease(), $by), 'released'],
    'rejects it' => [fn (Decider $by) => rejectWhole(toRelease(), $by), 'rejected'],
    'accepts a receipt' => [function (Decider $by): ExpenseRequest {
        $request = ExpenseRequest::factory()->reimbursement()->status(RequestStatus::InReview)->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id]);
        $line = ExpenseLine::factory()->actual()->create(['tenant_id' => test()->tenant->id, 'request_id' => $request->id, 'photo_path' => 'receipts/x.jpg']);
        resolve(ReviewLine::class)->handle($line->id, true, $by, null);

        return $request;
    }, 'approved'],
    'marks it paid' => [function (Decider $by): ExpenseRequest {
        $request = ExpenseRequest::factory()->reimbursement()->status(RequestStatus::Approved)->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id]);

        return resolve(MarkPaid::class)->handle($request->id, $by);
    }, 'settled'],
    'confirms its return' => [function (Decider $by): ExpenseRequest {
        $request = ExpenseRequest::factory()->status(RequestStatus::Approved)->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id]);

        return resolve(ConfirmReturn::class)->handle($request->id, $by);
    }, 'settled'],
    'resolves it overdue' => [function (Decider $by): ExpenseRequest {
        $request = ExpenseRequest::factory()->status(RequestStatus::Released)->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id, 'overdue_at' => now()]);

        return resolve(ResolveOverdue::class)->handle($request->id, OverdueResolution::Payroll, $by);
    }, 'settled'],
]);

it('never lets the owner decide their own request while someone else approves as accounting', function (): void {
    $this->owner->forceFill(['email' => 'ana@acme.test'])->save();
    $request = toRelease();

    expect(fn () => release($request, Decider::owner($this->owner->id)))->toThrow(AuthorizationException::class);
    expect($request->refresh()->status)->toBe(RequestStatus::AwaitingAccounting);

    $this->actingAs($this->owner)->get(route('tenant.expenses.requests.show', [$this->tenant, $request]))
        ->assertInertia(fn (Assert $page) => $page->where('canDecide', false)->where('ownRequest', true));
    $this->post(route('tenant.expenses.requests.release', [$this->tenant, $request]))->assertForbidden();
});

it('lets the owner alone release their own advance from the panel', function (): void {
    DB::table('model_has_roles')->where('model_id', $this->carla->id)->delete();
    $this->owner->forceFill(['email' => 'ana@acme.test'])->save();
    $request = toRelease();

    $this->actingAs($this->owner)->get(route('tenant.expenses.requests.show', [$this->tenant, $request]))
        // Nobody else decides it: the page does not say someone else will.
        ->assertInertia(fn (Assert $page) => $page->where('canDecide', true)->where('ownRequest', false));
    $this->post(route('tenant.expenses.requests.release', [$this->tenant, $request]))->assertRedirect();

    expect($request->refresh()->status)->toBe(RequestStatus::Released);
});

it('keeps what accounting decided in the audit trail', function (bool $releases, string $event): void {
    $request = toRelease();

    $releases ? release($request, Decider::accountant($this->carla->id)) : rejectWhole($request, Decider::accountant($this->carla->id));

    $entry = AuditEntry::query()->sole();
    expect($entry->only(['event', 'subject_id']))->toBe(['event' => $event, 'subject_id' => $request->id])
        ->and($entry->metadata)->toEqual(['employee_id' => $this->ana->id, 'kind' => 'advance', 'amount_cents' => 4_200_00, ...($releases ? ['released_cents' => 4_200_00] : [])]);
})->with([
    'released' => [true, 'expenses.advance_released'],
    'rejected' => [false, 'expenses.advance_rejected'],
]);

it('keeps in the audit trail what was given of an advance released for less than was approved', function (Closure $by, string $event): void {
    release(toRelease(), $by(), 3_000_00);

    expect(AuditEntry::query()->sole()->only(['event', 'metadata']))->toMatchArray(['event' => $event])
        ->and(AuditEntry::query()->sole()->metadata)->toMatchArray(['amount_cents' => 4_200_00, 'released_cents' => 3_000_00]);
})->with([
    'accounting' => [fn () => Decider::accountant(test()->carla->id), 'expenses.advance_released'],
    'the owner in its place' => [fn () => Decider::owner(test()->owner->id), 'expenses.decided_by_owner'],
]);

it('lets nobody of another company decide it', function (): void {
    $request = toRelease();
    workIn(Tenant::factory()->create());

    expect(fn () => release($request, Decider::accountant($this->carla->id)))->toThrow(ModelNotFoundException::class);
});

it('keeps a row of accounting without a level and a row of a manager with one', function (): void {
    $request = toRelease();
    $row = ['tenant_id' => $this->tenant->id, 'request_id' => $request->id, 'decision' => ApprovalDecision::Approved, 'decided_at' => now()];

    expect(fn () => DB::transaction(fn () => ExpenseApproval::query()->create([...$row, 'level' => null, 'approver_employee_id' => null, 'decided_by_user_id' => null])))->toThrow(QueryException::class, 'expense_approvals_accounting_by_a_user')
        ->and(fn () => DB::transaction(fn () => ExpenseApproval::query()->create([...$row, 'level' => 1, 'approver_employee_id' => null, 'decided_by_user_id' => $this->carla->id])))->toThrow(QueryException::class, 'expense_approvals_manager_step_or_accounting');
});

it('takes no decider without an account', function (): void {
    expect(fn () => release(toRelease(), Decider::manager($this->ana->id)))->toThrow(AuthorizationException::class);
});

it('tells the person their reimbursement was paid', function (): void {
    $request = ExpenseRequest::factory()->reimbursement()->status(RequestStatus::Approved)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);

    resolve(MarkPaid::class)->handle($request->id, Decider::accountant($this->carla->id));

    Queue::assertPushed(ExpenseDecided::class, fn (ExpenseDecided $job): bool => $job->requestId === $request->id && $job->status === RequestStatus::Settled && ! $job->cancelled);
});
