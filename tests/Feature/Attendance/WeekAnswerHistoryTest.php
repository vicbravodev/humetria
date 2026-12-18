<?php

declare(strict_types=1);

use App\Modules\Attendance\Actions\ConfirmWeek;
use App\Modules\Attendance\Actions\DisputeWeek;
use App\Modules\Attendance\Actions\ReopenWeeks;
use App\Modules\Attendance\Actions\ResolveDispute;
use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Enums\WeekAnswerEvent;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\WeekAnswer;
use App\Modules\Attendance\Support\WeekAnswerHistory;
use App\Modules\Attendance\Support\WeekDigest;
use App\Modules\Attendance\Support\WeekPeriod;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\WorkerAccess\Models\WorkerBadge;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use Carbon\CarbonImmutable;
use Database\Factories\Organization\EmployeeFactory;
use Database\Factories\Signatures\SignatureFactory;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Queue;

mutates(ConfirmWeek::class, DisputeWeek::class, ResolveDispute::class, ReopenWeeks::class, WeekAnswer::class, WeekAnswerHistory::class);

beforeEach(function (): void {
    // Wednesday 11 November 2026, 12:00 in Mexico City: the week of 2 November is over.
    $this->travelTo(CarbonImmutable::parse('2026-11-11 18:00:00', 'UTC'));
    $this->tenant = Tenant::factory()->create(['slug' => 'acme']);
    workIn($this->tenant);
    $this->center = WorkCenter::factory()->for($this->tenant)->create();
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id]);
    $this->device = WorkerCredential::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    $this->badge = WorkerBadge::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    $this->hr = memberOf($this->tenant, TenantRole::Hr);
    $this->monday = CarbonImmutable::parse('2026-11-02', 'America/Mexico_City');
    foreach ([[MarkType::Start, '2026-11-03 09:00'], [MarkType::End, '2026-11-03 17:00']] as [$type, $local]) {
        AttendanceMark::factory()->create([
            'tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $this->center->id,
            'type' => $type, 'marked_at' => CarbonImmutable::parse($local, 'America/Mexico_City')->utc(),
        ]);
    }
    $this->digest = fn (): string => WeekDigest::of($this->ana->id, WeekPeriod::ofDate($this->monday, 'America/Mexico_City'));
});

describe('what is written when the person answers', function (): void {
    it('keeps a confirmation with its key and the version of the week they read', function (): void {
        resolve(ConfirmWeek::class)->handle($this->ana->id, $this->monday, $this->device->id, ($this->digest)());

        expect(WeekAnswer::query()->sole())
            ->employee_id->toBe($this->ana->id)
            ->week_start->toDateString()->toBe('2026-11-02')
            ->event->toBe(WeekAnswerEvent::Confirmed)
            ->credential_id->toBe($this->device->id)
            ->badge_id->toBeNull()
            ->digest->toBe(($this->digest)())
            ->reason->toBeNull();
    });

    it('keeps a dispute made at the tablet with its badge and its reason', function (): void {
        resolve(DisputeWeek::class)->handle($this->ana->id, $this->monday, 'El martes salí a las 18:00, no a las 17:00.', null, ($this->digest)(), $this->badge->id);

        expect(WeekAnswer::query()->sole())
            ->event->toBe(WeekAnswerEvent::Disputed)
            ->badge_id->toBe($this->badge->id)
            ->credential_id->toBeNull()
            ->reason->toBe('El martes salí a las 18:00, no a las 17:00.');
    });

    it('keeps a confirmation signed with an acta by that acta, with no key nor badge', function (): void {
        $acta = SignatureFactory::new()->createOne(['tenant_id' => $this->tenant->id, 'signer_employee_id' => $this->ana->id, 'kind' => 'attendance.week']);

        resolve(ConfirmWeek::class)->handle($this->ana->id, $this->monday, null, ($this->digest)(), signatureId: $acta->id);

        expect(WeekAnswer::query()->sole())
            ->signature_id->toBe($acta->id)
            ->credential_id->toBeNull()
            ->badge_id->toBeNull();
    });

    it('does not write again when a confirmed week is confirmed again', function (): void {
        resolve(ConfirmWeek::class)->handle($this->ana->id, $this->monday, $this->device->id, ($this->digest)());
        resolve(ConfirmWeek::class)->handle($this->ana->id, $this->monday, $this->device->id, ($this->digest)());

        expect(WeekAnswer::query()->count())->toBe(1);
    });
});

describe('what survives the week going back to pending', function (): void {
    it('keeps the dispute, RH\'s resolution and the reopening, in order, after the row is cleared', function (): void {
        Queue::fake();
        $week = resolve(DisputeWeek::class)->handle($this->ana->id, $this->monday, 'El martes salí a las 18:00, no a las 17:00.', null, ($this->digest)(), $this->badge->id);
        resolve(ResolveDispute::class)->handle($week->id, $this->hr->id, 'Revisamos el lector: salió a las 17:00. Confirma de nuevo.');
        resolve(ConfirmWeek::class)->handle($this->ana->id, $this->monday, $this->device->id, ($this->digest)());
        resolve(ReopenWeeks::class)->forAbsence('leave-request', $this->ana->id, '2026-11-03', '2026-11-03');

        expect($week->fresh())->reason->toBeNull()->badge_id->toBeNull()
            ->and(WeekAnswer::query()->orderBy('seq')->get()->map(fn (WeekAnswer $answer): string => $answer->event->value)->all())
            ->toBe(['disputed', 'resolved', 'confirmed', 'reopened']);

        $resolved = WeekAnswer::query()->where('event', WeekAnswerEvent::Resolved)->sole();
        expect($resolved)->note->toBe('Revisamos el lector: salió a las 17:00. Confirma de nuevo.')->resolved_by->toBe($this->hr->id)
            ->and(WeekAnswer::query()->where('event', WeekAnswerEvent::Disputed)->sole())
            ->reason->toBe('El martes salí a las 18:00, no a las 17:00.')->badge_id->toBe($this->badge->id);
    });
});

describe('integrity', function (): void {
    it('refuses to change an answer', function (): void {
        resolve(ConfirmWeek::class)->handle($this->ana->id, $this->monday, $this->device->id, ($this->digest)());

        expect(fn () => WeekAnswer::query()->sole()->update(['digest' => str_repeat('a', 64)]))->toThrow(QueryException::class, 'insert-only');
    });

    it('refuses to delete an answer', function (): void {
        resolve(ConfirmWeek::class)->handle($this->ana->id, $this->monday, $this->device->id, ($this->digest)());

        expect(fn () => WeekAnswer::query()->sole()->delete())->toThrow(QueryException::class, 'insert-only');
    });

    it('does not show one company the answers of another', function (): void {
        resolve(ConfirmWeek::class)->handle($this->ana->id, $this->monday, $this->device->id, ($this->digest)());

        $other = Tenant::factory()->create(['slug' => 'other']);
        workIn($other);

        expect(WeekAnswer::query()->count())->toBe(0);

        workIn($this->tenant);

        expect(WeekAnswer::query()->count())->toBe(1);
    });
});
