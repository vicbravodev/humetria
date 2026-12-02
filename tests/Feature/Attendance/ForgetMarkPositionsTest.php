<?php

declare(strict_types=1);

use App\Modules\Attendance\Actions\ForgetMarkPositions;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\AttendancePolicy;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Log;

mutates(ForgetMarkPositions::class);

/*
 * Each night the marks older than their company's retention (criterio 7.1) lose their position (criterio 3.4); their time,
 * type, method, center and correction stay as evidence (criterio 5.4).
 */

/** A mark of `$tenant` with its position, received at `$at`. */
function markReceivedAt(Tenant $tenant, CarbonImmutable $at): AttendanceMark
{
    return AttendanceMark::factory()->located()->create(['tenant_id' => $tenant->id, 'marked_at' => $at, 'created_at' => $at]);
}

/** @return list<string> the ids of the marks that still have a position, sorted. */
function locatedIds(): array
{
    return DB::table('attendance_marks')->whereNotNull('latitude')->orderBy('id')->pluck('id')->all();
}

beforeEach(function (): void {
    // To the second: the column keeps seconds, so a mark received «exactly» N months ago is exactly that.
    $this->freezeSecond();
});

it('forgets the position of the marks older than the retention and keeps everything else of them', function (): void {
    $tenant = Tenant::factory()->create();
    $old = markReceivedAt($tenant, now()->toImmutable()->subMonthsNoOverflow(13));
    $recent = markReceivedAt($tenant, now()->toImmutable()->subMonthsNoOverflow(2));
    $before = (array) DB::table('attendance_marks')->where('id', $old->id)->first();
    Log::spy();

    expect(resolve(ForgetMarkPositions::class)->handle())->toBe(1);

    $after = (array) DB::table('attendance_marks')->where('id', $old->id)->first();
    $position = array_flip(['latitude', 'longitude', 'accuracy_m', 'distance_m', 'zone_id']);
    expect(array_filter(array_intersect_key($after, $position), fn (mixed $value): bool => $value !== null))->toBe([])
        ->and(array_diff_key($after, $position))->toBe(array_diff_key($before, $position))
        ->and(locatedIds())->toBe([$recent->id]);
    Log::shouldHaveReceived('info')->with('attendance.positions_forgotten', ['count' => 1]);
});

it('forgets a position exactly when the retention ends, not a day before', function (): void {
    $tenant = Tenant::factory()->create();
    AttendancePolicy::factory()->create(['tenant_id' => $tenant->id, 'retention_months' => 18]);
    $due = markReceivedAt($tenant, now()->toImmutable()->subMonthsNoOverflow(18));
    $dayEarly = markReceivedAt($tenant, now()->toImmutable()->subMonthsNoOverflow(18)->addDay());
    $secondEarly = markReceivedAt($tenant, now()->toImmutable()->subMonthsNoOverflow(18)->addSecond());

    expect(resolve(ForgetMarkPositions::class)->handle())->toBe(1)
        ->and(locatedIds())->toBe(collect([$dayEarly->id, $secondEarly->id])->sort()->values()->all())
        ->and(AttendanceMark::query()->withoutGlobalScopes()->findOrFail($due->id)->latitude)->toBeNull();
});

it('counts the retention of each company, never another\'s, and 12 months while a company has saved no policy', function (): void {
    $longer = Tenant::factory()->create();
    AttendancePolicy::factory()->create(['tenant_id' => $longer->id, 'retention_months' => 24]);
    $keptLonger = markReceivedAt($longer, now()->toImmutable()->subMonthsNoOverflow(13));
    markReceivedAt($longer, now()->toImmutable()->subMonthsNoOverflow(25));
    $default = Tenant::factory()->create();
    markReceivedAt($default, now()->toImmutable()->subMonthsNoOverflow(13));
    $keptDefault = markReceivedAt($default, now()->toImmutable()->subMonthsNoOverflow(11));

    expect(resolve(ForgetMarkPositions::class)->handle())->toBe(2)
        ->and(locatedIds())->toBe(collect([$keptLonger->id, $keptDefault->id])->sort()->values()->all());
});

it('changes nothing when run again, and leaves alone the old marks that never had a position', function (): void {
    $tenant = Tenant::factory()->create();
    markReceivedAt($tenant, now()->toImmutable()->subMonthsNoOverflow(13));
    $unlocated = AttendanceMark::factory()->create(['tenant_id' => $tenant->id, 'created_at' => now()->subMonthsNoOverflow(13)]);

    expect(resolve(ForgetMarkPositions::class)->handle())->toBe(1)
        ->and(resolve(ForgetMarkPositions::class)->handle())->toBe(0)
        ->and(AttendanceMark::query()->withoutGlobalScopes()->findOrFail($unlocated->id)->created_at->toDateTimeString())->toBe(now()->subMonthsNoOverflow(13)->toDateTimeString());
});

it('goes in batches until no old position is left', function (int $marks): void {
    $tenant = Tenant::factory()->create();
    foreach (range(1, $marks) as $month) {
        markReceivedAt($tenant, now()->toImmutable()->subMonthsNoOverflow(12 + $month));
    }

    expect(resolve(ForgetMarkPositions::class)->handle(batch: 2))->toBe($marks)
        ->and(locatedIds())->toBe([]);
})->with([4, 5]);

it('keeps forgetting in the other companies when one fails, and reports the failure', function (): void {
    Exceptions::fake();
    $failing = Tenant::factory()->create();
    $kept = markReceivedAt($failing, now()->toImmutable()->subMonthsNoOverflow(13));
    $other = Tenant::factory()->create();
    markReceivedAt($other, now()->toImmutable()->subMonthsNoOverflow(13));
    failToEnter($failing->id);

    expect(resolve(ForgetMarkPositions::class)->handle())->toBe(1)
        ->and(locatedIds())->toBe([$kept->id]);
    Exceptions::assertReported(RuntimeException::class);
});

it('runs from the command and says how many it forgot', function (): void {
    markReceivedAt(Tenant::factory()->create(), now()->toImmutable()->subMonthsNoOverflow(13));

    $this->artisan('attendance:forget-positions')->expectsOutput('Ubicaciones borradas: 1')->assertSuccessful();
});
