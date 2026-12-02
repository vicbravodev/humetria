<?php

declare(strict_types=1);

use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\AttendancePolicy;
use App\Modules\Attendance\Models\AttendanceZone;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/*
 * The position of a mark (coordinates, precision, distance and zone, criterio 3.4) is a personal datum kept only for the
 * company's retention (criterio 7.1). The marks stay append-only (criterio 5.4): the database lets one UPDATE through, the
 * one that clears the position of a mark older than its company's retention, and nothing else.
 */

/** A mark taken at a zone of its center, with its position, `$monthsAgo` months ago (received then). */
function locatedMark(int $monthsAgo, ?Tenant $tenant = null): AttendanceMark
{
    $zone = AttendanceZone::factory()->create(['tenant_id' => ($tenant ?? Tenant::factory()->create())->id]);

    return AttendanceMark::factory()->create([
        'tenant_id' => $zone->tenant_id,
        'work_center_id' => $zone->work_center_id,
        'zone_id' => $zone->id,
        'latitude' => '19.432600',
        'longitude' => '-99.133200',
        'accuracy_m' => 12.5,
        'distance_m' => 8.0,
        'marked_at' => now()->subMonthsNoOverflow($monthsAgo),
        'created_at' => now()->subMonthsNoOverflow($monthsAgo),
    ]);
}

const CLEAR_POSITION = 'update attendance_marks set latitude = null, longitude = null, accuracy_m = null, distance_m = null, zone_id = null where id = ?';

it('lets the position of a mark older than its company\'s retention be cleared, and nothing else of it changes', function (): void {
    $mark = locatedMark(13);
    $before = (array) DB::table('attendance_marks')->where('id', $mark->id)->first();

    DB::update(CLEAR_POSITION, [$mark->id]);

    $after = (array) DB::table('attendance_marks')->where('id', $mark->id)->first();
    $position = ['latitude', 'longitude', 'accuracy_m', 'distance_m', 'zone_id'];
    expect(array_intersect_key($after, array_flip($position)))->toEqual(array_fill_keys($position, null))
        ->and(array_diff_key($after, array_flip($position)))->toBe(array_diff_key($before, array_flip($position)));
});

it('refuses to clear the position of a mark still inside its company\'s retention', function (): void {
    $mark = locatedMark(11);

    expect(fn () => DB::update(CLEAR_POSITION, [$mark->id]))->toThrow(QueryException::class, 'attendance_marks is append-only');
});

it('measures the retention of each mark\'s own company, never another\'s', function (): void {
    $longer = Tenant::factory()->create();
    AttendancePolicy::factory()->create(['tenant_id' => $longer->id, 'retention_months' => 24]);
    $kept = locatedMark(13, $longer);
    $old = locatedMark(25, $longer);
    $otherCompany = locatedMark(13);

    // In a savepoint: the refusal leaves the rest of the test's transaction usable.
    expect(fn () => DB::transaction(fn () => DB::update(CLEAR_POSITION, [$kept->id])))->toThrow(QueryException::class, 'attendance_marks is append-only');
    DB::update(CLEAR_POSITION, [$old->id]);
    DB::update(CLEAR_POSITION, [$otherCompany->id]);

    expect(DB::table('attendance_marks')->whereNull('latitude')->pluck('id')->sort()->values()->all())->toBe(collect([$old->id, $otherCompany->id])->sort()->values()->all());
});

it('refuses any other change to an old mark, even together with clearing its position', function (string $sql): void {
    $mark = locatedMark(13);

    expect(fn () => DB::update($sql, [$mark->id]))->toThrow(QueryException::class, 'attendance_marks is append-only');
})->with([
    'its time' => ["update attendance_marks set marked_at = marked_at - interval '1 hour' where id = ?"],
    'its time while clearing' => ["update attendance_marks set latitude = null, longitude = null, accuracy_m = null, distance_m = null, zone_id = null, marked_at = marked_at - interval '1 hour' where id = ?"],
    'its method while clearing' => ["update attendance_marks set latitude = null, longitude = null, accuracy_m = null, distance_m = null, zone_id = null, method = 'qr' where id = ?"],
    'a new position' => ['update attendance_marks set latitude = 20, longitude = -100 where id = ?'],
    'only part of the position' => ['update attendance_marks set latitude = null, longitude = null where id = ?'],
    'all but the zone' => ['update attendance_marks set latitude = null, longitude = null, accuracy_m = null, distance_m = null where id = ?'],
    'all but the distance' => ['update attendance_marks set latitude = null, longitude = null, accuracy_m = null, zone_id = null where id = ?'],
    'all but the precision' => ['update attendance_marks set latitude = null, longitude = null, distance_m = null, zone_id = null where id = ?'],
    'all but the longitude' => ['update attendance_marks set latitude = null, accuracy_m = null, distance_m = null, zone_id = null where id = ?'],
    'all but the latitude' => ['update attendance_marks set longitude = null, accuracy_m = null, distance_m = null, zone_id = null where id = ?'],
]);

it('still refuses to delete an old mark of a real company', function (): void {
    $mark = locatedMark(13);

    expect(fn () => DB::delete('delete from attendance_marks where id = ?', [$mark->id]))->toThrow(QueryException::class, 'attendance_marks is append-only');
});

it('still lets the demo company be wiped', function (): void {
    $demo = Tenant::factory()->create(['is_demo' => true]);
    $mark = locatedMark(1, $demo);

    DB::delete('delete from attendance_marks where id = ?', [$mark->id]);

    expect(DB::table('attendance_marks')->where('id', $mark->id)->exists())->toBeFalse();
});
