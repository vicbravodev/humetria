<?php

declare(strict_types=1);

use App\Modules\Expenses\Actions\CaptureExpense;
use App\Modules\Expenses\Actions\PruneDrafts;
use App\Modules\Expenses\Actions\SendReimbursement;
use App\Modules\Expenses\Actions\UpdateDraft;
use App\Modules\Expenses\Data\DraftChanges;
use App\Modules\Expenses\Data\DraftsToSend;
use App\Modules\Expenses\Data\LineDraft;
use App\Modules\Expenses\Jobs\ExpenseDraftsOnLeave;
use App\Modules\Expenses\Jobs\ExpenseDraftsPruneWarning;
use App\Modules\Expenses\Models\ExpenseCenter;
use App\Modules\Expenses\Models\ExpenseDraft;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Support\PersonLock;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\LockProbe;

mutates(PruneDrafts::class);

/*
 * The nightly cleanup of what people keep to ask for later (plan «Por enviar», §5, P5): an expense the person has not
 * changed in 90 days goes, with its files and their room, but only 7 days after the person was warned, once. It takes
 * each person's lock and reads their expenses again under it, so what they send, move or change at that moment stays.
 */

beforeEach(function (): void {
    draftsCompany();
    // Friday 20 November 2026, 01:10 in Mexico City.
    $this->travelTo('2026-11-20 07:10:00');
    Queue::fake();
});

afterEach(fn () => LockProbe::release());

/**
 * An expense Ana keeps, last changed by her at `$touched` and warned at `$warned` (UTC).
 *
 * @param  array<string, mixed>  $attributes
 */
function keptSince(string $touched, ?string $warned = null, array $attributes = []): ExpenseDraft
{
    return ExpenseDraft::factory()->create(['tenant_id' => test()->tenant->id, 'employee_id' => test()->ana->id, 'category_id' => test()->taxi->id, 'touched_at' => $touched, 'prune_warned_at' => $warned, ...$attributes]);
}

/** An expense of a person of another company with Gastos on in their work center, 90 days unchanged and warned 10 days ago. */
function draftOfAnotherCompany(): ExpenseDraft
{
    $tenant = Tenant::factory()->create();
    $center = WorkCenter::factory()->for($tenant)->create();
    ExpenseCenter::factory()->create(['tenant_id' => $tenant->id, 'work_center_id' => $center->id]);
    $person = Employee::factory()->create(['tenant_id' => $tenant->id, 'work_center_id' => $center->id]);

    return ExpenseDraft::factory()->create(['tenant_id' => $tenant->id, 'employee_id' => $person->id, 'touched_at' => '2026-08-01 18:00:00', 'prune_warned_at' => '2026-11-10 07:10:00']);
}

/** @return array<string, int> */
function pruneDrafts(): array
{
    return resolve(PruneDrafts::class)->handle();
}

function stillKept(ExpenseDraft $draft): bool
{
    return ExpenseDraft::query()->withoutGlobalScopes()->whereKey($draft->id)->exists();
}

it('warns the person once an expense has gone 83 days unchanged, at 8 in the morning, so it goes 7 days later', function (): void {
    // Saturday 29 August, 23:00 in Mexico City: 83 days ago. Sunday 30 August at midnight: 82.
    $old = keptSince('2026-08-30 05:00:00');
    $recent = keptSince('2026-08-30 06:00:00');

    expect(pruneDrafts()['warned'])->toBe(1)
        ->and($old->refresh()->prune_warned_at?->toDateTimeString())->toBe('2026-11-20 07:10:00')
        ->and($recent->refresh()->prune_warned_at)->toBeNull();

    $eight = CarbonImmutable::parse('2026-11-20 08:00:00', 'America/Mexico_City')->getTimestamp();
    Queue::assertPushed(ExpenseDraftsPruneWarning::class, fn (ExpenseDraftsPruneWarning $job): bool => $job->tenantId === $this->tenant->id
        && $job->employeeId === $this->ana->id && $job->delay instanceof DateTimeInterface && $job->delay->getTimestamp() === $eight);
});

it('warns the person once for all of their expenses, and never again', function (): void {
    keptSince('2026-08-01 18:00:00');
    keptSince('2026-08-02 18:00:00');

    expect(pruneDrafts()['warned'])->toBe(2)
        ->and(pruneDrafts()['warned'])->toBe(0);

    Queue::assertPushed(ExpenseDraftsPruneWarning::class, 1);
});

it('marks the warning without counting it as a change of the person', function (): void {
    $draft = keptSince('2026-08-29 18:00:00');
    $before = $draft->refresh()->only(['touched_at', 'updated_at']);

    pruneDrafts();

    expect($draft->refresh()->only(['touched_at', 'updated_at']))->toEqual($before);
});

it('drops an expense 90 days unchanged once its warning went 7 days before, not a day earlier', function (string $touched, string $warned, bool $dropped): void {
    $draft = keptSince($touched, $warned);

    expect(pruneDrafts()['pruned'])->toBe($dropped ? 1 : 0)
        ->and(stillKept($draft))->toBe(! $dropped);
})->with([
    // Saturday 22 August, 23:00 in Mexico City, is 90 days ago; Friday 13 November, 7.
    '90 days and 7 since the warning' => ['2026-08-23 05:00:00', '2026-11-14 05:59:59', true],
    '89 days' => ['2026-08-23 06:00:00', '2026-11-13 07:10:00', false],
    '6 days since the warning' => ['2026-08-01 18:00:00', '2026-11-14 06:00:00', false],
]);

it('drops it with its files after the change is saved, and gives their room back', function (): void {
    $draft = resolve(CaptureExpense::class)->handle((string) Str::uuid(), $this->ana->id, new LineDraft($this->taxi->id, 350_00, CarbonImmutable::parse('2026-08-01'), photo: draftsFixture('photo.jpg')));
    ExpenseDraft::query()->whereKey($draft->id)->toBase()->update(['touched_at' => '2026-08-01 18:00:00', 'prune_warned_at' => '2026-11-10 07:10:00']);

    pruneDrafts();

    expect(stillKept($draft))->toBeFalse()
        ->and(Storage::disk('fake-expense_files')->exists($draft->photo_path ?? 'none'))->toBeFalse()
        ->and(draftsRoomTaken())->toBe(0);
});

it('warns first an expense older than 90 days that was never warned, and drops it 7 days later', function (): void {
    $draft = keptSince('2026-05-01 18:00:00');

    expect(pruneDrafts())->toMatchArray(['warned' => 1, 'pruned' => 0])
        ->and(stillKept($draft))->toBeTrue();

    $this->travelTo('2026-11-26 07:10:00');
    expect(pruneDrafts()['pruned'])->toBe(0);

    $this->travelTo('2026-11-27 07:10:00');
    expect(pruneDrafts()['pruned'])->toBe(1)
        ->and(stillKept($draft))->toBeFalse();
});

it('keeps an expense the person changed after the warning, and warns again before it goes', function (): void {
    $draft = keptSince('2026-08-01 18:00:00', '2026-11-10 07:10:00');
    resolve(UpdateDraft::class)->handle($draft->id, $this->ana->id, new DraftChanges(amountCents: 300_00));

    expect(pruneDrafts())->toMatchArray(['warned' => 0, 'pruned' => 0])
        ->and(stillKept($draft))->toBeTrue();
});

it('cleans up every company and every person', function (): void {
    $ana = keptSince('2026-08-01 18:00:00', '2026-11-10 07:10:00');
    $beto = keptSince('2026-08-01 18:00:00', '2026-11-10 07:10:00', ['employee_id' => Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->office->id])->id]);
    $other = draftOfAnotherCompany();

    expect(pruneDrafts()['pruned'])->toBe(3)
        ->and(stillKept($ana) || stillKept($beto) || stillKept($other))->toBeFalse();
});

it('logs how many it warned and dropped of each person, by their id, and in all', function (): void {
    keptSince('2026-08-01 18:00:00', '2026-11-10 07:10:00', ['description' => 'Taxi a la clínica']);
    keptSince('2026-08-01 18:00:00');
    Log::spy();

    pruneDrafts();

    Log::shouldHaveReceived('info')->with('expenses.drafts_prune_warned', ['employee_id' => $this->ana->id, 'count' => 1])->once();
    Log::shouldHaveReceived('info')->with('expenses.drafts_pruned', ['employee_id' => $this->ana->id, 'count' => 1])->once();
    Log::shouldHaveReceived('info')->with('expenses.drafts_cleaned', ['warned' => 1, 'pruned' => 1, 'noticed' => 0])->once();
});

it('logs nothing of a person it neither warned nor dropped', function (): void {
    keptSince('2026-11-19 18:00:00');
    Log::spy();

    pruneDrafts();

    Log::shouldNotHaveReceived('info', ['expenses.drafts_prune_warned', Mockery::any()]);
    Log::shouldNotHaveReceived('info', ['expenses.drafts_pruned', Mockery::any()]);
    Log::shouldNotHaveReceived('info', ['expenses.drafts_leave_noticed', Mockery::any()]);
});

it('takes the lock of the person before it reads their expenses, and goes on with the other companies when one fails', function (): void {
    Exceptions::fake();
    $draft = keptSince('2026-08-01 18:00:00', '2026-11-10 07:10:00');
    $other = draftOfAnotherCompany();
    LockProbe::hold(PersonLock::TAKE, [PersonLock::key($this->ana->id)]);

    pruneDrafts();

    expect(stillKept($draft))->toBeTrue()
        ->and(stillKept($other))->toBeFalse();
    Exceptions::assertReported(fn (QueryException $timeout): bool => $timeout->getCode() === '55P03');
});

it('leaves what the person sends or changes as the cleanup reaches them, and the files the request now has', function (Closure $act, int $kept): void {
    $draft = resolve(CaptureExpense::class)->handle((string) Str::uuid(), $this->ana->id, new LineDraft($this->taxi->id, 350_00, CarbonImmutable::parse('2026-08-01'), photo: draftsFixture('photo.jpg')));
    ExpenseDraft::query()->whereKey($draft->id)->toBase()->update(['touched_at' => '2026-08-01 18:00:00', 'prune_warned_at' => '2026-11-10 07:10:00']);
    $acted = false;
    // The person acts the moment the cleanup holds their lock, before it reads anything.
    DB::listen(function (QueryExecuted $query) use (&$acted, $act, $draft): void {
        if (! $acted && str_contains($query->sql, "hashtext('expenses:person')")) {
            $acted = true;
            $act($draft);
        }
    });

    expect(pruneDrafts()['pruned'])->toBe(0)
        ->and(ExpenseDraft::query()->count() + ExpenseLine::query()->count())->toBe($kept)
        ->and(Storage::disk('fake-expense_files')->exists($draft->photo_path ?? 'none'))->toBeTrue();
})->with([
    'sent' => [fn (ExpenseDraft $draft) => resolve(SendReimbursement::class)->handle(new DraftsToSend(test()->ana->id, [$draft->id], 'Visita a Monterrey')), 1],
    'changed' => [fn (ExpenseDraft $draft) => resolve(UpdateDraft::class)->handle($draft->id, test()->ana->id, new DraftChanges(amountCents: 300_00)), 1],
]);

it('runs as a command every night at 01:10 in Mexico City, and reports what it did', function (): void {
    keptSince('2026-08-01 18:00:00', '2026-11-10 07:10:00');
    keptSince('2026-08-29 18:00:00');

    $this->artisan('expenses:prune-drafts')->expectsOutput('Gastos por enviar avisados: 1, borrados: 1, de bajas avisados: 0')->assertSuccessful();
});

it('warns and drops nothing while Gastos is off for the company or the person\'s work center, and forgets the warning', function (Closure $stop): void {
    $warned = keptSince('2026-08-01 18:00:00', '2026-11-10 07:10:00');
    $old = keptSince('2026-08-01 18:00:00', null, ['leave_noticed_at' => '2026-11-10 07:10:00']);
    $other = keptSince('2026-08-01 18:00:00', '2026-11-10 07:10:00', ['employee_id' => Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => WorkCenter::factory()->for($this->tenant)->create()->id])->id]);
    $stop();

    expect(pruneDrafts())->toMatchArray(['warned' => 0, 'pruned' => 0])
        ->and(stillKept($warned) && stillKept($old) && stillKept($other))->toBeTrue()
        ->and($warned->refresh()->prune_warned_at)->toBeNull()
        ->and($old->refresh()->prune_warned_at)->toBeNull()
        ->and($old->leave_noticed_at)->toBeNull();
    Queue::assertNothingPushed();
})->with([
    'the company' => [fn () => resolve(CompanyModules::class)->syncPlan(test()->tenant->id, ['vacations'], CarbonImmutable::now(config()->string('app.display_timezone')))],
    'the work center' => [fn () => ExpenseCenter::query()->delete()],
]);

it('keeps the forgetting of a frozen person off the clock of their last change', function (): void {
    $draft = keptSince('2026-08-01 18:00:00', '2026-11-10 07:10:00');
    $before = $draft->refresh()->only(['touched_at', 'updated_at']);
    ExpenseCenter::query()->delete();

    pruneDrafts();

    expect($draft->refresh()->only(['touched_at', 'updated_at']))->toEqual($before);
});

it('warns again once Gastos is back on, and drops 7 days later, never at once', function (): void {
    $draft = keptSince('2026-08-01 18:00:00', '2026-10-01 07:10:00');
    $center = ExpenseCenter::query()->sole();
    $center->delete();
    pruneDrafts();
    ExpenseCenter::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->office->id]);

    expect(pruneDrafts())->toMatchArray(['warned' => 1, 'pruned' => 0]);

    $this->travelTo('2026-11-27 07:10:00');
    expect(pruneDrafts()['pruned'])->toBe(1)
        ->and(stillKept($draft))->toBeFalse();
});

it('tells HR and accounting once of a person who left with expenses kept, without counting it as a change of the person', function (): void {
    $first = keptSince('2026-11-10 18:00:00');
    keptSince('2026-11-12 18:00:00');
    $before = $first->refresh()->only(['touched_at', 'updated_at']);
    $this->ana->forceFill(['deactivated_at' => '2026-11-19 20:00:00', 'terminated_on' => '2026-11-19'])->save();
    $hr = memberOf($this->tenant, TenantRole::Hr);

    expect(pruneDrafts())->toBe(['warned' => 0, 'pruned' => 0, 'noticed' => 2])
        ->and($first->refresh()->leave_noticed_at?->toDateTimeString())->toBe('2026-11-20 07:10:00')
        ->and($first->only(['touched_at', 'updated_at']))->toEqual($before)
        ->and(pruneDrafts()['noticed'])->toBe(0);

    // At once and by mail only, as accounting is told of an overdue advance.
    Queue::assertPushed(ExpenseDraftsOnLeave::class, 1);
    Queue::assertPushed(ExpenseDraftsOnLeave::class, fn (ExpenseDraftsOnLeave $job): bool => $job->tenantId === $this->tenant->id && $job->employeeId === $this->ana->id && $job->userId === $hr->id && $job->delay === null);
});

it('neither warns the person who left nor drops their expenses by the 90 days, and forgets their warning', function (): void {
    $warned = keptSince('2026-08-01 18:00:00', '2026-11-10 07:10:00');
    $old = keptSince('2026-08-01 18:00:00');
    $this->ana->forceFill(['deactivated_at' => '2026-11-19 20:00:00', 'terminated_on' => '2026-11-19'])->save();

    expect(pruneDrafts())->toMatchArray(['warned' => 0, 'pruned' => 0])
        ->and(stillKept($warned) && stillKept($old))->toBeTrue()
        ->and($warned->refresh()->prune_warned_at)->toBeNull();
    Queue::assertNotPushed(ExpenseDraftsPruneWarning::class);
});

it('forgets the notice of a person back at work, so HR and accounting are told again if they leave again', function (): void {
    $draft = keptSince('2026-08-29 18:00:00', null, ['leave_noticed_at' => '2026-11-10 07:10:00']);

    expect(pruneDrafts())->toBe(['warned' => 1, 'pruned' => 0, 'noticed' => 0])
        ->and($draft->refresh()->leave_noticed_at)->toBeNull();
    Queue::assertNotPushed(ExpenseDraftsOnLeave::class);
});

it('logs how many expenses of a person who left it told HR and accounting of, by their id', function (): void {
    keptSince('2026-11-10 18:00:00', null, ['description' => 'Taxi a la clínica']);
    $this->ana->forceFill(['deactivated_at' => '2026-11-19 20:00:00', 'terminated_on' => '2026-11-19'])->save();
    Log::spy();

    pruneDrafts();

    Log::shouldHaveReceived('info')->with('expenses.drafts_leave_noticed', ['employee_id' => $this->ana->id, 'count' => 1])->once();
    Log::shouldHaveReceived('info')->with('expenses.drafts_cleaned', ['warned' => 0, 'pruned' => 0, 'noticed' => 1])->once();
});

it('drops the expenses of a person who left 30 days after the day they left, never before 7 days after HR and accounting were told', function (?string $left, string $told, bool $dropped): void {
    $draft = keptSince('2026-11-01 18:00:00', null, ['leave_noticed_at' => $told]);
    $this->ana->forceFill(['deactivated_at' => '2026-10-01 20:00:00', 'terminated_on' => $left])->save();

    expect(pruneDrafts())->toMatchArray(['pruned' => $dropped ? 1 : 0, 'noticed' => 0])
        ->and(stillKept($draft))->toBe(! $dropped);
})->with([
    // Wednesday 21 October is 30 days ago in Mexico City; Friday 13 November, 7.
    '30 days and 7 since they were told' => ['2026-10-21', '2026-11-14 05:59:59', true],
    '29 days' => ['2026-10-22', '2026-11-01 07:10:00', false],
    '6 days since they were told' => ['2026-10-01', '2026-11-14 06:00:00', false],
    // Gone without a day: 30 days from the night HR and accounting were told.
    'without the day, 30 days since they were told' => [null, '2026-10-22 05:59:59', true],
    'without the day, 29 days since they were told' => [null, '2026-10-22 06:00:00', false],
]);

it('drops the expenses of a person who left with their files, and logs it', function (): void {
    $draft = resolve(CaptureExpense::class)->handle((string) Str::uuid(), $this->ana->id, new LineDraft($this->taxi->id, 350_00, CarbonImmutable::parse('2026-10-01'), photo: draftsFixture('photo.jpg')));
    ExpenseDraft::query()->whereKey($draft->id)->toBase()->update(['leave_noticed_at' => '2026-11-01 07:10:00']);
    $this->ana->forceFill(['deactivated_at' => '2026-10-01 20:00:00', 'terminated_on' => '2026-10-01'])->save();
    Log::spy();

    pruneDrafts();

    expect(stillKept($draft))->toBeFalse()
        ->and(Storage::disk('fake-expense_files')->exists($draft->photo_path ?? 'none'))->toBeFalse()
        ->and(draftsRoomTaken())->toBe(0);
    Log::shouldHaveReceived('info')->with('expenses.drafts_pruned', ['employee_id' => $this->ana->id, 'count' => 1])->once();
});

it('never drops the expenses of a person who left before HR and accounting are told, nor while Gastos is off', function (Closure $arrange): void {
    $draft = keptSince('2026-08-01 18:00:00', null, ['leave_noticed_at' => '2026-11-01 07:10:00']);
    $this->ana->forceFill(['deactivated_at' => '2026-09-01 20:00:00', 'terminated_on' => '2026-09-01'])->save();
    $arrange($draft);

    expect(pruneDrafts()['pruned'])->toBe(0)
        ->and(stillKept($draft))->toBeTrue();
})->with([
    'not told yet' => [fn (ExpenseDraft $draft) => $draft->forceFill(['leave_noticed_at' => null])->saveQuietly()],
    'Gastos off' => [fn () => ExpenseCenter::query()->delete()],
]);
