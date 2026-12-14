<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Expenses\Actions\ResolveOverdue;
use App\Modules\Expenses\Actions\RouteRequests;
use App\Modules\Expenses\Data\Decider;
use App\Modules\Expenses\Enums\LineStatus;
use App\Modules\Expenses\Enums\OverdueResolution;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Enums\SettledBy;
use App\Modules\Expenses\Exceptions\AlreadyDecided;
use App\Modules\Expenses\Jobs\ExpenseDecided;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Support\CompanyExpenseOverview;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Support\RoutePermissions;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

mutates(ResolveOverdue::class);

// An advance not proven by its day (diseño §5.6): accounting, or the owner in its place, records what was done about it
// (returned, deducted from the payroll or taken as income of the person) and it is settled. The platform moves no money.

beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create(['slug' => 'acme']);
    workIn($this->tenant);
    // Thursday 26 November 2026, noon in Mexico City: the advance was due on Wednesday 25.
    $this->travelTo('2026-11-26 18:00:00');
    Queue::fake();
    $this->ana = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Ana Solís', 'email' => 'ana@acme.test']);
    $this->carla = accountantOf($this->tenant);
    $this->owner = inRoster(ownerOf($this->tenant), $this->tenant);
});

/** An advance of Ana of $5,000, given and overdue since today. */
function overdueAdvance(): ExpenseRequest
{
    return ExpenseRequest::factory()->status(RequestStatus::Released)->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id, 'amount_cents' => 5_000_00, 'released_cents' => 5_000_00, 'overdue_at' => now()]);
}

function resolveOverdue(ExpenseRequest $advance, OverdueResolution $how, ?Decider $by = null): ExpenseRequest
{
    return resolve(ResolveOverdue::class)->handle($advance->id, $how, $by ?? Decider::accountant(test()->carla->id));
}

it('settles an overdue advance deducted from the payroll, recording how, and tells the person', function (): void {
    $advance = resolveOverdue(overdueAdvance(), OverdueResolution::Payroll)->refresh();

    expect($advance->only(['status', 'overdue_resolution', 'returned_cents', 'settled_by']))->toBe(['status' => RequestStatus::Settled, 'overdue_resolution' => OverdueResolution::Payroll, 'returned_cents' => null, 'settled_by' => SettledBy::Overdue])
        ->and($advance->settled_at?->toDateTimeString())->toBe('2026-11-26 18:00:00');
    $entry = AuditEntry::query()->sole();
    expect($entry->event)->toBe('expenses.overdue_resolved')
        ->and($entry->metadata)->toEqual(['employee_id' => $this->ana->id, 'resolution' => 'payroll', 'released_cents' => 5_000_00, 'returned_cents' => null]);
    Queue::assertPushed(ExpenseDecided::class, fn (ExpenseDecided $job): bool => $job->requestId === $advance->id && $job->status === RequestStatus::Settled);
});

it('records as returned what was given and not accepted as proven', function (): void {
    $advance = overdueAdvance();
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $advance->id, 'category_id' => ExpenseCategory::factory()->create(['tenant_id' => $this->tenant->id])->id, 'amount_cents' => 1_200_00, 'status' => LineStatus::Accepted]);

    expect(resolveOverdue($advance, OverdueResolution::Returned)->refresh()->returned_cents)->toBe(3_800_00);
});

it('keeps the owner resolving in place of accounting in the audit trail', function (): void {
    resolveOverdue(overdueAdvance(), OverdueResolution::Income, Decider::owner($this->owner->id));

    expect(AuditEntry::query()->sole()->only(['event', 'metadata']))->toEqual(['event' => 'expenses.decided_by_owner', 'metadata' => ['employee_id' => $this->ana->id, 'resolution' => 'income', 'released_cents' => 5_000_00, 'returned_cents' => null]]);
});

it('resolves an overdue advance once, and only one still overdue', function (Closure $request, string $error): void {
    expect(fn () => resolveOverdue($request(), OverdueResolution::Payroll))->toThrow($error);
})->with([
    'already resolved' => [fn () => resolveOverdue(overdueAdvance(), OverdueResolution::Returned), AlreadyDecided::class],
    'proof sent late' => [fn () => tap(overdueAdvance())->update(['status' => RequestStatus::InReview]), AlreadyDecided::class],
    'not overdue yet' => [fn () => tap(overdueAdvance())->update(['overdue_at' => null]), ValidationException::class],
]);

it('never lets an accountant resolve what they asked for themself', function (): void {
    $this->carla->forceFill(['email' => 'ana@acme.test'])->save();
    $advance = overdueAdvance();

    expect(fn () => resolveOverdue($advance, OverdueResolution::Payroll))->toThrow(AuthorizationException::class);
    expect($advance->refresh()->status)->toBe(RequestStatus::Released);
});

// Final ruling #2: an advance in review past its day with a receipt rejected and none left to review waits on the person:
// it is under «Vencidos» and resolved as one never proven, until the person replaces the receipt.
it('resolves an overdue advance in review that waits on the person, and lets it go once a receipt is replaced', function (): void {
    $advance = ExpenseRequest::factory()->status(RequestStatus::InReview)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'amount_cents' => 5_000_00, 'released_cents' => 5_000_00, 'overdue_at' => now()]);
    ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $advance->id, 'amount_cents' => 1_200_00, 'status' => LineStatus::Accepted]);
    $rejected = ExpenseLine::factory()->actual()->create(['tenant_id' => $this->tenant->id, 'request_id' => $advance->id, 'amount_cents' => 800_00, 'status' => LineStatus::Rejected, 'rejection_reason' => 'La foto no se lee.']);

    $this->actingAs($this->carla)->get(route('tenant.expenses.requests.index', [$this->tenant, 'tab' => 'overdue']))
        ->assertInertia(fn (Assert $page) => $page->where('counts.overdue', 1)->where('requests.data.0.id', $advance->id)->where('requests.data.0.statusLabel', 'Vencido'));
    $this->get(route('tenant.expenses.requests.show', [$this->tenant, $advance]))->assertInertia(fn (Assert $page) => $page->where('canResolveOverdue', true)->where('request.statusLabel', 'Vencido'));
    expect(resolve(CompanyExpenseOverview::class)->snapshot()->overdue)->toBe(1);

    $rejected->update(['status' => LineStatus::Pending, 'rejection_reason' => null]);
    $this->get(route('tenant.expenses.requests.index', [$this->tenant, 'tab' => 'overdue']))->assertInertia(fn (Assert $page) => $page->where('counts.overdue', 0));
    $this->get(route('tenant.expenses.requests.show', [$this->tenant, $advance]))->assertInertia(fn (Assert $page) => $page->where('canResolveOverdue', false)->where('request.statusLabel', 'En revisión'));
    expect(fn () => resolveOverdue($advance, OverdueResolution::Payroll))->toThrow(AlreadyDecided::class);

    $rejected->update(['status' => LineStatus::Rejected, 'rejection_reason' => 'La foto no se lee.']);
    expect(resolveOverdue($advance, OverdueResolution::Returned)->refresh()->only(['status', 'returned_cents']))->toBe(['status' => RequestStatus::Settled, 'returned_cents' => 3_800_00]);
});

it('scenario 4: the overdue advance waits under «Vencidos» until accounting resolves it with the payroll from the panel', function (): void {
    expect(RoutePermissions::for('tenant.expenses.requests.overdue'))->toBe('approve-expenses-accounting');
    $advance = ExpenseRequest::factory()->status(RequestStatus::Released)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    resolve(RouteRequests::class)->handle();
    workIn($this->tenant);

    $this->actingAs($this->carla)->get(route('tenant.expenses.requests.index', [$this->tenant, 'tab' => 'overdue']))
        ->assertInertia(fn (Assert $page) => $page->where('counts.overdue', 1)->where('requests.data.0.id', $advance->id));
    $this->get(route('tenant.expenses.requests.show', [$this->tenant, $advance]))
        ->assertInertia(fn (Assert $page) => $page->where('canResolveOverdue', true)->where('request.overdueResolution', null));

    $this->post(route('tenant.expenses.requests.overdue', [$this->tenant, $advance]), ['resolution' => 'payroll'])
        ->assertRedirect(route('tenant.expenses.requests.show', [$this->tenant, $advance]))
        ->assertInertiaFlash('toast', ['type' => 'success', 'message' => 'Anticipo vencido resuelto.']);

    expect($advance->refresh()->overdue_resolution)->toBe(OverdueResolution::Payroll);
    $this->get(route('tenant.expenses.requests.index', [$this->tenant, 'tab' => 'overdue']))
        ->assertInertia(fn (Assert $page) => $page->where('counts.overdue', 0));
    $this->get(route('tenant.expenses.requests.show', [$this->tenant, $advance]))
        ->assertInertia(fn (Assert $page) => $page->where('canResolveOverdue', false)->where('request.overdueResolution', 'Descuento por nómina'));
});

it('asks how it was resolved, from the three ways', function (mixed $resolution): void {
    $advance = overdueAdvance();

    $this->actingAs($this->carla)->post(route('tenant.expenses.requests.overdue', [$this->tenant, $advance]), ['resolution' => $resolution])
        ->assertSessionHasErrors('resolution');
    expect($advance->refresh()->status)->toBe(RequestStatus::Released);
})->with([null, 'forgiven']);

it('keeps an accountant from resolving their own before reading what they sent, and does not offer it', function (): void {
    $this->carla->forceFill(['email' => 'ana@acme.test'])->save();
    $advance = overdueAdvance();

    $this->actingAs($this->carla)->get(route('tenant.expenses.requests.show', [$this->tenant, $advance]))->assertInertia(fn (Assert $page) => $page->where('canResolveOverdue', false));
    $this->post(route('tenant.expenses.requests.overdue', [$this->tenant, $advance]), [])->assertForbidden()->assertSessionHasNoErrors();
});

it('tells a late answer that it was resolved first', function (): void {
    $advance = overdueAdvance();
    resolveOverdue($advance, OverdueResolution::Returned);

    $this->actingAs($this->carla)->post(route('tenant.expenses.requests.overdue', [$this->tenant, $advance]), ['resolution' => 'payroll'])
        ->assertInertiaFlash('toast', ['type' => 'error', 'message' => 'Ya se resolvió.']);
});
