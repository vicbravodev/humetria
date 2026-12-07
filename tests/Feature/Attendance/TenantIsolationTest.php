<?php

declare(strict_types=1);

use App\Modules\Attendance\Actions\AcceptAgreement;
use App\Modules\Attendance\Models\AgreementAcceptance;
use App\Modules\Attendance\Models\AttendanceAgreement;
use App\Modules\Attendance\Models\AttendanceCenterMode;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\AttendanceOfflineMark;
use App\Modules\Attendance\Models\AttendancePersonCenter;
use App\Modules\Attendance\Models\AttendancePolicy;
use App\Modules\Attendance\Models\AttendanceSchedule;
use App\Modules\Attendance\Models\CorrectionRequest;
use App\Modules\Attendance\Models\KioskDevice;
use App\Modules\Attendance\Models\MarkReview;
use App\Modules\Attendance\Models\MissingExitNotice;
use App\Modules\Attendance\Models\OvertimeDay;
use App\Modules\Attendance\Models\OvertimeDecision;
use App\Modules\Attendance\Models\WeeklyConfirmation;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use Database\Factories\Organization\EmployeeFactory;

/*
 * Company A reads none of company B's attendance data. By URL it is pinned when the panel pages exist.
 */
it('does not read the marks of another company with a query', function (): void {
    $a = Tenant::factory()->create();
    $b = Tenant::factory()->create();
    $markOfB = AttendanceMark::factory()->create(['tenant_id' => $b->id]);

    workIn($a);
    expect(AttendanceMark::query()->count())->toBe(0)
        ->and(AttendanceMark::query()->find($markOfB->id))->toBeNull();

    workIn($b);
    expect(AttendanceMark::query()->count())->toBe(1);
});

it('does not read the schedules or the policy of another company with a query', function (): void {
    $a = Tenant::factory()->create();
    $b = Tenant::factory()->create();
    AttendanceSchedule::factory()->create(['tenant_id' => $b->id]);
    AttendancePolicy::factory()->create(['tenant_id' => $b->id]);

    workIn($a);
    expect(AttendanceSchedule::query()->count())->toBe(0)
        ->and(AttendancePolicy::query()->count())->toBe(0);

    workIn($b);
    expect(AttendanceSchedule::query()->count())->toBe(1)
        ->and(AttendancePolicy::query()->count())->toBe(1);
});

it('does not read the mode of a center of another company with a query', function (): void {
    $a = Tenant::factory()->create();
    $b = Tenant::factory()->create();
    $modeOfB = AttendanceCenterMode::factory()->create(['tenant_id' => $b->id]);

    workIn($a);
    expect(AttendanceCenterMode::query()->find($modeOfB->id))->toBeNull();

    workIn($b);
    expect(AttendanceCenterMode::query()->count())->toBe(1);
});

it('does not read the centers a person of another company also marks in with a query', function (): void {
    $a = Tenant::factory()->create();
    $b = Tenant::factory()->create();
    $centerOfB = AttendancePersonCenter::factory()->create(['tenant_id' => $b->id]);

    workIn($a);
    expect(AttendancePersonCenter::query()->find($centerOfB->id))->toBeNull();

    workIn($b);
    expect(AttendancePersonCenter::query()->count())->toBe(1);
});

it('does not read the QR screens of another company with a query', function (): void {
    $a = Tenant::factory()->create();
    $b = Tenant::factory()->create();
    $kioskOfB = KioskDevice::factory()->create(['tenant_id' => $b->id]);

    workIn($a);
    expect(KioskDevice::query()->find($kioskOfB->id))->toBeNull();

    workIn($b);
    expect(KioskDevice::query()->count())->toBe(1);
});

it('does not read the agreement or the acceptances of another company with a query', function (): void {
    $a = Tenant::factory()->create();
    $b = Tenant::factory()->create();
    workIn($b);
    $ana = EmployeeFactory::new()->create(['tenant_id' => $b->id]);
    resolve(AcceptAgreement::class)->handle($ana->id, WorkerCredential::factory()->create(['tenant_id' => $b->id, 'employee_id' => $ana->id])->id, 1);

    workIn($a);
    expect(AttendanceAgreement::query()->count())->toBe(0)
        ->and(AgreementAcceptance::query()->count())->toBe(0);

    workIn($b);
    expect(AttendanceAgreement::query()->count())->toBe(1)
        ->and(AgreementAcceptance::query()->count())->toBe(1);
});

it('does not read the linked devices of another company with a query', function (): void {
    $a = Tenant::factory()->create();
    $b = Tenant::factory()->create();
    $deviceOfB = WorkerCredential::factory()->create(['tenant_id' => $b->id]);

    workIn($a);
    expect(WorkerCredential::query()->find($deviceOfB->id))->toBeNull();

    workIn($b);
    expect(WorkerCredential::query()->count())->toBe(1);
});

it('does not read the weekly confirmations of another company with a query', function (): void {
    $a = Tenant::factory()->create();
    $b = Tenant::factory()->create();
    $weekOfB = WeeklyConfirmation::factory()->create(['tenant_id' => $b->id]);

    workIn($a);
    expect(WeeklyConfirmation::query()->find($weekOfB->id))->toBeNull();

    workIn($b);
    expect(WeeklyConfirmation::query()->count())->toBe(1);
});

it('does not read the overtime days or their decisions of another company with a query', function (): void {
    $a = Tenant::factory()->create();
    $b = Tenant::factory()->create();
    $dayOfB = OvertimeDay::factory()->create(['tenant_id' => $b->id]);
    $decisionOfB = OvertimeDecision::factory()->create(['tenant_id' => $b->id, 'employee_id' => $dayOfB->employee_id]);

    workIn($a);
    expect(OvertimeDay::query()->find($dayOfB->id))->toBeNull()
        ->and(OvertimeDecision::query()->find($decisionOfB->id))->toBeNull();

    workIn($b);
    expect(OvertimeDay::query()->count())->toBe(1)
        ->and(OvertimeDecision::query()->count())->toBe(1);
});

it('does not read the correction requests of another company with a query', function (): void {
    $a = Tenant::factory()->create();
    $b = Tenant::factory()->create();
    $requestOfB = CorrectionRequest::factory()->create(['tenant_id' => $b->id]);

    workIn($a);
    expect(CorrectionRequest::query()->find($requestOfB->id))->toBeNull();

    workIn($b);
    expect(CorrectionRequest::query()->count())->toBe(1);
});

it('does not read the offline deliveries of another company with a query', function (): void {
    $a = Tenant::factory()->create();
    $b = Tenant::factory()->create();
    $deliveryOfB = AttendanceOfflineMark::factory()->create(['tenant_id' => $b->id]);

    workIn($a);
    expect(AttendanceOfflineMark::query()->find($deliveryOfB->id))->toBeNull();

    workIn($b);
    expect(AttendanceOfflineMark::query()->count())->toBe(1);
});

it('does not read the reviews of another company with a query', function (): void {
    $a = Tenant::factory()->create();
    $b = Tenant::factory()->create();
    $reviewOfB = MarkReview::factory()->create(['tenant_id' => $b->id]);

    workIn($a);
    expect(MarkReview::query()->find($reviewOfB->id))->toBeNull();

    workIn($b);
    expect(MarkReview::query()->count())->toBe(1);
});

it('does not read or change the notices of a day with no exit of another company with a query', function (): void {
    $a = Tenant::factory()->create();
    $b = Tenant::factory()->create();
    workIn($b);
    $noticeOfB = MissingExitNotice::query()->create(['tenant_id' => $b->id, 'employee_id' => EmployeeFactory::new()->create(['tenant_id' => $b->id])->id, 'date' => '2026-11-09']);

    workIn($a);
    expect(MissingExitNotice::query()->find($noticeOfB->id))->toBeNull()
        ->and(MissingExitNotice::query()->whereKey($noticeOfB->id)->delete())->toBe(0);

    workIn($b);
    expect(MissingExitNotice::query()->count())->toBe(1);
});
