<?php

declare(strict_types=1);

use App\Modules\Attendance\Actions\CorrectMarkDirectly;
use App\Modules\Attendance\Actions\ResolveCorrection;
use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Jobs\SendCorrectionAnswer;
use App\Modules\Attendance\Jobs\SendMarkCorrected;
use App\Modules\Attendance\Listeners\MailUndeliveredNotice;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\CorrectionRequest;
use App\Modules\Attendance\Notifications\MarkCorrectedNotice;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\WorkerAccess\Events\PortalNoticeUndelivered;
use App\Modules\WorkerAccess\Models\SentNotice;
use App\Modules\WorkerAccess\Notifications\PortalNoticeMessage;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

mutates(SendMarkCorrected::class, MarkCorrectedNotice::class);

/*
 * RH corrected a mark of a person on its own (no request first): the person is told through the channel the company puts first
 * for them, with the day of the mark in the zone of their center and nothing else (never the time, the note or who). A correction
 * that answers a request is told by attendance_correction_v1 alone.
 */

beforeEach(function (): void {
    // Wednesday 11 November 2026.
    $this->travelTo(CarbonImmutable::parse('2026-11-11 18:00:00', 'UTC'));
    workIn($this->tenant = whatsAppFirstCompany(['trade_name' => 'Autopartes Demo', 'slug' => 'autopartes']));
    $this->center = WorkCenter::factory()->for($this->tenant)->create(['timezone' => 'America/Tijuana']);
    $this->ana = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id, 'name' => 'Ana Ruiz', 'email' => 'ana@autopartes.test', 'mobile' => '+528186875767']);
    $this->hr = memberOf($this->tenant, TenantRole::Hr);
    AttendanceMark::factory()->create([
        'tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $this->center->id, 'timezone' => 'America/Tijuana',
        'type' => MarkType::Start, 'marked_at' => CarbonImmutable::parse('2026-11-03 15:00', 'America/Tijuana')->utc(),
    ]);
    // Tuesday 3 November at 23:30 in Tijuana: already Wednesday the 4th in UTC and in Mexico City.
    $this->end = AttendanceMark::factory()->create([
        'tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $this->center->id, 'timezone' => 'America/Tijuana',
        'type' => MarkType::End, 'marked_at' => CarbonImmutable::parse('2026-11-03 23:30', 'America/Tijuana')->utc(),
    ]);
    Notification::fake();
    Queue::fake();
});

function correctAnaDirectly(object $test, ?string $local): AttendanceMark
{
    return resolve(CorrectMarkDirectly::class)->handle($test->end->id, $local, 'Salió a las 23:00, el lector falló.', $test->hr->id);
}

it('queues the notice in the company once RH corrects a mark directly, after the commit, with two more tries after a mail hiccup', function (): void {
    $correction = correctAnaDirectly($this, '2026-11-03 23:00');

    Queue::assertPushed(SendMarkCorrected::class, fn (SendMarkCorrected $job): bool => $job->tenantId === $this->tenant->id && $job->markId === $correction->id && ! $job->mailOnly
        && $job instanceof Illuminate\Contracts\Queue\ShouldQueueAfterCommit && $job->tries === 3 && $job->backoff === [60, 300]);
});

it('tells the person by WhatsApp the day of the mark in the zone of their center, whose button opens their week', function (): void {
    $correction = correctAnaDirectly($this, '2026-11-03 23:00');

    app()->call([new SendMarkCorrected($this->tenant->id, $correction->id), 'handle']);

    expect(whatsAppNotices())->toBe([['attendance_mark_corrected_v1', $this->ana->id, ['Autopartes Demo', 'martes 3 de noviembre']]])
        ->and(SentNotice::query()->sole()->route_name)->toBe('attendance.device.week.show')
        ->and(SentNotice::query()->sole()->subject_id)->toBe($correction->id);
    Notification::assertSentOnDemand(PortalNoticeMessage::class);
    Notification::assertSentOnDemandTimes(MarkCorrectedNotice::class, 0);
});

it('says the day of the mark it voided too', function (): void {
    $correction = correctAnaDirectly($this, null);

    app()->call([new SendMarkCorrected($this->tenant->id, $correction->id), 'handle']);

    expect(whatsAppNotices())->toBe([['attendance_mark_corrected_v1', $this->ana->id, ['Autopartes Demo', 'martes 3 de noviembre']]]);
});

it('mails who has no mobile, as usted, that a mark of that day was corrected and where to see it, with nothing else', function (): void {
    $this->ana->update(['mobile' => null]);
    $correction = correctAnaDirectly($this, '2026-11-03 23:00');
    Log::spy();

    app()->call([new SendMarkCorrected($this->tenant->id, $correction->id), 'handle']);

    expect(whatsAppNotices())->toBe([]);
    Notification::assertSentOnDemand(MarkCorrectedNotice::class, function (MarkCorrectedNotice $notification, array $channels, object $notifiable): bool {
        $mail = $notification->toMail($notifiable);
        $html = (string) $mail->render();

        return $notifiable->routes['mail'] === 'ana@autopartes.test' && $channels === ['mail']
            && $mail->subject === 'Autopartes Demo corrigió una marca de su asistencia'
            && $mail->greeting === 'Hola, Ana Ruiz'
            && $mail->introLines === ['Autopartes Demo corrigió una marca de su asistencia del martes 3 de noviembre. Puede revisarla en su semana, en su portal.']
            && $mail->actionText === 'Ver mi semana'
            && $mail->actionUrl === route('attendance.device.week.show', 'autopartes')
            && ! str_contains($html, 'lector') && ! str_contains($html, '23:');
    });
    Log::shouldHaveReceived('info')->withArgs(fn (string $message, array $context = []): bool => $message === 'attendance.mark_correction_mailed' && $context === ['mark_id' => $correction->id]);
});

it('tells nobody of a mark that is not a correction, a person who left or a company that may not use Asistencia', function (Closure $arrange): void {
    $correction = correctAnaDirectly($this, '2026-11-03 23:00');
    $markId = $arrange($this, $correction);

    app()->call([new SendMarkCorrected($this->tenant->id, $markId), 'handle']);
    app()->call([new SendMarkCorrected($this->tenant->id, $markId, mailOnly: true), 'handle']);

    expect(whatsAppNotices())->toBe([]);
    Notification::assertNothingSent();
})->with([
    'a mark of the person' => [fn ($test) => $test->end->id],
    'an id that is no mark' => [fn () => 'not-a-mark'],
    'the person left' => [function ($test, AttendanceMark $correction): string {
        $test->ana->update(['deactivated_at' => now()]);

        return $correction->id;
    }],
    'the company may not be used' => [function ($test, AttendanceMark $correction): string {
        Tenant::query()->whereKey($test->tenant->id)->update(suspension());

        return $correction->id;
    }],
]);

it('mails the notice when its WhatsApp could not be delivered', function (): void {
    $correction = correctAnaDirectly($this, '2026-11-03 23:00');
    (new MailUndeliveredNotice)->handle(new PortalNoticeUndelivered($this->tenant->id, 'attendance_mark_corrected_v1', $correction->id, $this->ana->id));

    Queue::assertPushed(SendMarkCorrected::class, fn (SendMarkCorrected $job): bool => $job->markId === $correction->id && $job->mailOnly);
    app()->call([new SendMarkCorrected($this->tenant->id, $correction->id, mailOnly: true), 'handle']);

    expect(whatsAppNotices())->toBe([]);
    Notification::assertSentOnDemandTimes(MarkCorrectedNotice::class, 1);
});

it('does not tell a correction that answers a request by this notice: the answer to the request says it', function (?string $replaces): void {
    $request = CorrectionRequest::factory()->create([
        'tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'mark_id' => $replaces === null ? null : $this->end->id,
        'type' => $replaces === null ? MarkType::Start : MarkType::End,
        'proposed_at' => CarbonImmutable::parse($replaces ?? '2026-11-04 09:00', 'America/Tijuana')->utc(),
    ]);

    resolve(ResolveCorrection::class)->handle($request->id, true, $this->hr->id, null);

    Queue::assertNotPushed(SendMarkCorrected::class);
    Queue::assertPushed(SendCorrectionAnswer::class);
})->with([
    'a mark it replaces' => ['2026-11-03 23:00'],
    'a mark the person forgot' => [null],
]);
