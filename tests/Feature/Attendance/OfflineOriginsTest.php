<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Attendance\Enums\ReviewDecision;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\AttendanceOfflineMark;
use App\Modules\Attendance\Support\OfflineOrigins;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Database\Factories\Attendance\AttendanceOfflineMarkFactory;
use Database\Factories\Attendance\MarkReviewFactory;
use Database\Factories\Organization\EmployeeFactory;
use Illuminate\Support\Facades\DB;

mutates(OfflineOrigins::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-11 18:00:00', 'UTC'));
    $this->tenant = Tenant::factory()->create();
    workIn($this->tenant);
    $center = WorkCenter::factory()->for($this->tenant)->create();
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $center->id]);
});

/** A mark Ana made without a connection, delivered and accepted, at `$local` in Mexico City. */
function originDelivery(string $local, bool $deviceKey = false): AttendanceOfflineMark
{
    $factory = AttendanceOfflineMarkFactory::new()->accepted();

    return ($deviceKey ? $factory->deviceKey() : $factory)->createOne([
        'tenant_id' => test()->ana->tenant_id, 'employee_id' => test()->ana->id, 'work_center_id' => test()->ana->work_center_id,
        'declared_at' => CarbonImmutable::parse($local, 'America/Mexico_City')->utc(),
        'ticket_issued_at' => CarbonImmutable::parse($local, 'America/Mexico_City')->utc()->subHour(),
        'received_at' => CarbonImmutable::parse($local, 'America/Mexico_City')->utc()->addHour(),
    ]);
}

it('says which key signed each mark made without a connection, with its review in force and the mark it reviewed', function (): void {
    $passkey = originDelivery('2026-11-10 08:00');
    $device = originDelivery('2026-11-10 18:00', deviceKey: true);
    $reviewer = User::factory()->create();
    MarkReviewFactory::new()->create(['tenant_id' => $this->tenant->id, 'mark_id' => $device->mark_id, 'reviewer_id' => $reviewer->id, 'seq' => 0]);
    $online = AttendanceMark::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);

    $origins = OfflineOrigins::of([$passkey->mark_id, $device->mark_id, $online->id]);

    expect($origins)->toHaveCount(2)
        ->and($origins[$passkey->mark_id])->toBe([
            'signer' => 'passkey', 'untouched' => true, 'decision' => null,
            'markedAt' => '2026-11-10 14:00:00+00', 'timezone' => 'America/Mexico_City', 'reviewerId' => null, 'reviewedAt' => null, 'positionMissing' => false,
        ])
        ->and($origins[$device->mark_id]['signer'])->toBe('device_key')
        ->and($origins[$device->mark_id]['untouched'])->toBeTrue()
        ->and($origins[$device->mark_id]['decision'])->toBe(ReviewDecision::Verified->value)
        ->and($origins[$device->mark_id]['reviewerId'])->toBe($reviewer->id)
        ->and($origins[$device->mark_id]['reviewedAt'])->toBeString()
        ->and($origins[$device->mark_id]['markedAt'])->toBe('2026-11-11 00:00:00+00');
});

it('says whether the delivery came flagged with no position (criterio 3.3.1)', function (): void {
    $flagged = AttendanceOfflineMarkFactory::new()->accepted()->flagged(App\Modules\Attendance\Enums\ReviewFlag::WideInterval, App\Modules\Attendance\Enums\ReviewFlag::NoPosition)->createOne([
        'tenant_id' => $this->ana->tenant_id, 'employee_id' => $this->ana->id, 'work_center_id' => $this->ana->work_center_id,
        'declared_at' => CarbonImmutable::parse('2026-11-10 08:00', 'America/Mexico_City')->utc(),
        'ticket_issued_at' => CarbonImmutable::parse('2026-11-10 07:00', 'America/Mexico_City')->utc(),
        'received_at' => CarbonImmutable::parse('2026-11-10 09:00', 'America/Mexico_City')->utc(),
    ]);
    $quiet = originDelivery('2026-11-10 18:00');

    $origins = OfflineOrigins::of([$flagged->mark_id, $quiet->mark_id]);

    expect($origins[$flagged->mark_id]['positionMissing'])->toBeTrue()
        ->and($origins[$quiet->mark_id]['positionMissing'])->toBeFalse();
});

it('names the key of the root for a correction of a mark made without a connection, as not untouched', function (): void {
    $delivery = originDelivery('2026-11-10 08:00', deviceKey: true);
    $root = AttendanceMark::query()->findOrFail($delivery->mark_id);
    $first = AttendanceMark::factory()->correcting($root)->create(['marked_at' => $root->marked_at?->addMinutes(5)]);
    $second = AttendanceMark::factory()->correcting($first)->create(['marked_at' => $root->marked_at?->addMinutes(10)]);

    $origins = OfflineOrigins::of([$second->id]);

    expect(array_keys($origins))->toBe([$second->id])
        ->and($origins[$second->id]['signer'])->toBe('device_key')
        ->and($origins[$second->id]['untouched'])->toBeFalse()
        ->and($origins[$second->id]['markedAt'])->toBe('2026-11-10 14:00:00+00');
});

it('reads nothing of another company and asks nothing without marks', function (): void {
    $delivery = originDelivery('2026-11-10 08:00');
    workIn(Tenant::factory()->create());

    expect(OfflineOrigins::of([$delivery->mark_id]))->toBe([]);

    DB::enableQueryLog();
    expect(OfflineOrigins::of([]))->toBe([])
        ->and(DB::getQueryLog())->toBe([]);
});
