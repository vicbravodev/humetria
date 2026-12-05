<?php

declare(strict_types=1);

use App\Contracts\PendingWork;
use App\Data\PendingItem;
use App\Modules\Attendance\Enums\CorrectionStatus;
use App\Modules\Attendance\Enums\OvertimeStatus;
use App\Modules\Attendance\Models\AttendanceOfflineMark;
use App\Modules\Attendance\Models\AttendancePolicy;
use App\Modules\Attendance\Models\CorrectionRequest;
use App\Modules\Attendance\Support\AttendancePendingWork;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Database\Factories\Attendance\AttendanceOfflineMarkFactory;
use Database\Factories\Attendance\MarkReviewFactory;
use Database\Factories\Attendance\OvertimeDayFactory;

mutates(AttendancePendingWork::class);

beforeEach(function (): void {
    workIn($this->tenant = Tenant::factory()->create(['slug' => 'acme']));
    $this->travelTo('2026-11-04 18:00:00');
    $this->hr = memberHolding($this->tenant, ['manage-attendance', 'view-attendance']);
    $this->center = WorkCenter::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Planta Apodaca', 'timezone' => 'America/Tijuana']);
    $this->ana = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id, 'name' => 'Ana Solís']);
    $this->source = resolve(AttendancePendingWork::class);
});

/** @param  array<string, mixed>  $attributes */
function correctionOf(Employee $person, array $attributes = []): CorrectionRequest
{
    return CorrectionRequest::factory()->create(['tenant_id' => $person->tenant_id, 'employee_id' => $person->id, ...$attributes]);
}

/** An accepted mark made without a connection by `$person`, received at `$receivedAt` (now when null). */
function offlineMarkOf(Employee $person, ?string $receivedAt = null): AttendanceOfflineMark
{
    $now = now();
    test()->travelTo($receivedAt ?? $now);
    $delivery = AttendanceOfflineMarkFactory::new()->accepted()->createOne(['tenant_id' => $person->tenant_id, 'employee_id' => $person->id, 'work_center_id' => $person->work_center_id]);
    test()->travelTo($now);

    return $delivery;
}

it('is one of the sources of Pendientes, of Asistencia', function (): void {
    expect(array_map(fn (PendingWork $source): string => $source::class, [...app()->tagged(PendingWork::TAG)]))->toContain(AttendancePendingWork::class)
        ->and($this->source->module())->toBe('attendance');
});

it('applies only to whoever manages attendance', function (): void {
    expect($this->source->appliesTo($this->hr))->toBeTrue()
        ->and($this->source->appliesTo(memberOf($this->tenant, TenantRole::Committee)))->toBeFalse();
});

it('brings a pending correction: the day of the mark in the person\'s center, who asked, their center and where to answer it', function (): void {
    // 05:00 UTC on the 3rd is still the 2nd in Tijuana; the request arrived at 03:00 UTC on the 4th, the 3rd in Mexico City.
    $request = correctionOf($this->ana, ['proposed_at' => '2026-11-03 05:00:00', 'created_at' => '2026-11-04 03:00:00']);
    correctionOf($this->ana, ['status' => CorrectionStatus::Rejected, 'resolved_by' => $this->hr->id, 'resolved_at' => '2026-11-04 10:00:00', 'note' => 'Sin evidencia.']);

    expect($this->source->items($this->hr, 10))->toEqual([new PendingItem(
        'attendance',
        'Corrección del 2 nov · 1 marca',
        'Ana Solís',
        'Planta Apodaca',
        '2026-11-03',
        null,
        "/admin/acme/attendance/corrections?status=pending&request={$request->id}",
        'Revisar',
    )])->and($this->source->count($this->hr))->toBe(1);
});

it('brings the corrections of one day of a person as one row, with how many marks, that of the one waiting longest', function (): void {
    $first = correctionOf($this->ana, ['proposed_at' => '2026-11-02 15:00:00', 'day' => '2026-11-02', 'created_at' => '2026-11-03 18:00:00']);
    foreach (['2026-11-02 19:00:00', '2026-11-03 01:00:00', '2026-11-03 07:00:00'] as $at) {
        correctionOf($this->ana, ['proposed_at' => $at, 'day' => '2026-11-02', 'created_at' => '2026-11-04 03:00:00']);
    }
    correctionOf($this->ana, ['proposed_at' => '2026-11-03 18:00:00', 'day' => '2026-11-03', 'created_at' => '2026-11-04 04:00:00']);

    $items = $this->source->items($this->hr, 10);

    expect($this->source->count($this->hr))->toBe(2)
        ->and(array_map(fn (PendingItem $item): string => $item->title, $items))->toBe(['Corrección del 2 nov · 4 marcas', 'Corrección del 3 nov · 1 marca'])
        ->and($items[0]->href)->toBe("/admin/acme/attendance/corrections?status=pending&request={$first->id}");
});

it('brings a mark made without a connection that nobody reviewed, opened in its queue, not a reviewed nor a rejected one', function (): void {
    $pending = offlineMarkOf($this->ana, '2026-11-02 03:00:00');
    MarkReviewFactory::new()->createOne(['tenant_id' => $this->tenant->id, 'mark_id' => offlineMarkOf($this->ana)->mark_id]);
    AttendanceOfflineMarkFactory::new()->createOne(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $this->center->id]);

    expect($this->source->items($this->hr, 10))->toEqual([new PendingItem(
        'attendance',
        'Marca sin conexión por revisar',
        'Ana Solís',
        'Planta Apodaca',
        '2026-11-01',
        null,
        "/admin/acme/attendance/corrections?status=offline&request={$pending->mark_id}",
        'Revisar',
    )])->and($this->source->count($this->hr))->toBe(1);
});

it('hands the one that has waited longest first, of both kinds, up to the limit, and counts them all', function (): void {
    offlineMarkOf($this->ana, '2026-11-03 18:00:00');
    correctionOf($this->ana, ['created_at' => '2026-11-01 18:00:00']);
    offlineMarkOf($this->ana, '2026-11-02 18:00:00');
    // Of another day: two requests of one day are one row.
    correctionOf($this->ana, ['created_at' => '2026-11-04 17:00:00', 'proposed_at' => '2026-11-02 18:00:00']);

    $since = fn (int $limit): array => array_map(fn (PendingItem $item): string => $item->since, $this->source->items($this->hr, $limit));

    expect($since(1))->toBe(['2026-11-01'])
        ->and($since(3))->toBe(['2026-11-01', '2026-11-02', '2026-11-03'])
        ->and($since(10))->toBe(['2026-11-01', '2026-11-02', '2026-11-03', '2026-11-04'])
        ->and($this->source->count($this->hr))->toBe(4);
});

it('never brings the corrections nor the marks of another company', function (): void {
    $other = Tenant::factory()->create();
    $stranger = Employee::factory()->create(['tenant_id' => $other->id]);
    correctionOf($stranger);
    offlineMarkOf($stranger);

    expect($this->source->items($this->hr, 10))->toBe([])
        ->and($this->source->count($this->hr))->toBe(0);
});

it('counts both kinds in one query, and whether a day with overtime waits in two more', function (): void {
    correctionOf($this->ana);
    offlineMarkOf($this->ana);

    // Its roles and permissions, which a panel page has already read.
    $this->source->appliesTo($this->hr);

    // The corrections and the marks; the policy and whether a day with overtime waits (OvertimeRules::days).
    $this->expectsDatabaseQueryCount(3);
    expect($this->source->count($this->hr))->toBe(2);
});

it('reads its rows in the same queries whatever their number', function (): void {
    foreach (range(1, 3) as $ignored) {
        $person = Employee::factory()->create(['tenant_id' => $this->tenant->id]);
        correctionOf($person);
        offlineMarkOf($person);
        pendingOvertimeOf($person, '2026-11-02');
    }
    AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'overtime_requires_authorization' => true]);

    // Its roles and permissions, which a panel page has already read.
    $this->source->appliesTo($this->hr);

    // The corrections, the marks, the people and their areas, the work centers, their zones, the company's zone and its slug;
    // the policy, the oldest day with overtime to authorize and how many wait.
    $this->expectsDatabaseQueryCount(10);
    expect($this->source->items($this->hr, 10))->toHaveCount(7);
});

it('needs the page it links to: whoever may resolve but not view attendance gets nothing', function (): void {
    workIn($company = Tenant::factory()->create());
    $blind = memberHolding($company, ['manage-attendance']);
    $person = Employee::factory()->create(['tenant_id' => $company->id]);
    correctionOf($person);
    offlineMarkOf($person);

    expect($this->source->appliesTo($blind))->toBeFalse()
        ->and($this->source->count($blind))->toBe(0)
        ->and($this->source->items($blind, 10))->toBe([]);
});

/** A day with overtime of `$person` on `$date`, in `$status`. */
function pendingOvertimeOf(Employee $person, string $date, OvertimeStatus $status = OvertimeStatus::Pending): void
{
    OvertimeDayFactory::new()->createOne(['tenant_id' => $person->tenant_id, 'employee_id' => $person->id, 'date' => $date, 'status' => $status]);
}

describe('the days with overtime to authorize', function (): void {
    beforeEach(function (): void {
        $this->policy = AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'overtime_requires_authorization' => true]);
    });

    it('brings them as one row that opens the queue, from the oldest day, and counts it once', function (): void {
        pendingOvertimeOf($this->ana, '2026-10-28');
        pendingOvertimeOf($this->ana, '2026-10-26');
        pendingOvertimeOf($this->ana, '2026-10-27', OvertimeStatus::Authorized);
        pendingOvertimeOf(Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id]), '2026-10-30');

        expect($this->source->items($this->hr, 10))->toEqual([new PendingItem(
            'attendance',
            '3 días de horas extra por autorizar',
            null,
            null,
            '2026-10-26',
            null,
            '/admin/acme/attendance/overtime',
            'Revisar',
        )])->and($this->source->count($this->hr))->toBe(1);
    });

    it('says one day in the singular', function (): void {
        pendingOvertimeOf($this->ana, '2026-11-02');

        expect($this->source->items($this->hr, 10)[0]->title)->toBe('1 día de horas extra por autorizar');
    });

    it('takes one place beside the corrections and the marks, by its oldest day, and adds one to the count', function (): void {
        correctionOf($this->ana, ['created_at' => '2026-11-01 18:00:00']);
        offlineMarkOf($this->ana, '2026-11-03 18:00:00');
        pendingOvertimeOf($this->ana, '2026-11-02');
        pendingOvertimeOf($this->ana, '2026-11-03');

        expect(array_map(fn (PendingItem $item): string => $item->title, $this->source->items($this->hr, 10)))->toBe([
            'Corrección del 4 nov · 1 marca',
            '2 días de horas extra por autorizar',
            'Marca sin conexión por revisar',
        ])->and($this->source->count($this->hr))->toBe(3);
    });

    it('brings nothing of them when nobody asks to authorize overtime, nor when every day is decided', function (): void {
        pendingOvertimeOf($this->ana, '2026-11-02', OvertimeStatus::NotAuthorized);

        expect($this->source->items($this->hr, 10))->toBe([])
            ->and($this->source->count($this->hr))->toBe(0);

        pendingOvertimeOf($this->ana, '2026-11-03');
        $this->policy->update(['overtime_requires_authorization' => false]);

        expect($this->source->items($this->hr, 10))->toBe([])
            ->and($this->source->count($this->hr))->toBe(0);
    });
});
