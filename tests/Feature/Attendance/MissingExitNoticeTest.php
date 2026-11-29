<?php

declare(strict_types=1);

use App\Modules\Attendance\Actions\CloseDays;
use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Events\DayClosed;
use App\Modules\Attendance\Jobs\SendMissingExit;
use App\Modules\Attendance\Listeners\MailUndeliveredNotice;
use App\Modules\Attendance\Listeners\WarnMissingExit;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\MissingExitNotice;
use App\Modules\Attendance\Notifications\MissingExit;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\WorkerAccess\Events\PortalNoticeUndelivered;
use App\Modules\WorkerAccess\Models\SentNotice;
use App\Modules\WorkerAccess\Notifications\PortalNoticeMessage;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

mutates(WarnMissingExit::class, SendMissingExit::class, MissingExit::class);

/*
 * A closed day was left with no exit: the person is told once, through the channel the company puts first for them, the day and
 * that they may ask for the correction. The nightly close runs every 15 minutes per center and keeps no state, so the day is
 * claimed in the database (one row per person and day) before anything is queued.
 */

beforeEach(function (): void {
    // Wednesday 11 November 2026, 00:15 in Mexico City: Monday the 9th ended a whole day ago.
    $this->travelTo(CarbonImmutable::parse('2026-11-11 06:15:00', 'UTC'));
    workIn($this->tenant = whatsAppFirstCompany(['trade_name' => 'Autopartes Demo', 'slug' => 'autopartes']));
    $this->center = WorkCenter::factory()->for($this->tenant)->create();
    $this->ana = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id, 'name' => 'Ana Ruiz', 'email' => 'ana@autopartes.test', 'mobile' => '+528186875767']);
    Notification::fake();
    Queue::fake();
});

function claimMissingExit(object $test): MissingExitNotice
{
    resolve(WarnMissingExit::class)->handle(new DayClosed($test->ana->id, '2026-11-09', true));

    return MissingExitNotice::query()->sole();
}

it('claims the day once and queues one notice, after the commit, with two more tries after a mail hiccup, however many times it closes', function (): void {
    resolve(WarnMissingExit::class)->handle(new DayClosed($this->ana->id, '2026-11-09', true));
    resolve(WarnMissingExit::class)->handle(new DayClosed($this->ana->id, '2026-11-09', true));

    $claim = MissingExitNotice::query()->sole();
    expect($claim->employee_id)->toBe($this->ana->id)->and($claim->date->toDateString())->toBe('2026-11-09')->and($claim->tenant_id)->toBe($this->tenant->id);
    Queue::assertPushedTimes(SendMissingExit::class, 1);
    Queue::assertPushed(SendMissingExit::class, fn (SendMissingExit $job): bool => $job->tenantId === $this->tenant->id && $job->noticeId === $claim->id && ! $job->mailOnly
        && $job instanceof Illuminate\Contracts\Queue\ShouldQueueAfterCommit && $job->tries === 3 && $job->backoff === [60, 300]);
});

it('holds the notice of the nightly close until 8 in the morning: no message at midnight', function (): void {
    resolve(WarnMissingExit::class)->handle(new DayClosed($this->ana->id, '2026-11-09', true));

    Queue::assertPushed(SendMissingExit::class, fn (SendMissingExit $job): bool => $job->delay instanceof DateTimeInterface && $job->delay->getTimestamp() === CarbonImmutable::parse('2026-11-11 08:00:00', 'America/Mexico_City')->getTimestamp());
});

it('claims nothing for a day closed with its exit', function (): void {
    resolve(WarnMissingExit::class)->handle(new DayClosed($this->ana->id, '2026-11-09', false));

    expect(MissingExitNotice::query()->count())->toBe(0);
    Queue::assertNothingPushed();
});

it('tells a person once of the day the nightly close leaves with no exit, closed again every 15 minutes', function (): void {
    AttendanceMark::factory()->create([
        'tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $this->center->id,
        'type' => MarkType::Start, 'marked_at' => CarbonImmutable::parse('2026-11-09 09:00', 'America/Mexico_City')->utc(),
    ]);

    resolve(CloseDays::class)->center($this->tenant->id, $this->center->id);
    resolve(CloseDays::class)->center($this->tenant->id, $this->center->id);

    Queue::assertPushedTimes(SendMissingExit::class, 1);
});

it('keeps one row per person and day in the database', function (): void {
    claimMissingExit($this);

    expect(fn () => MissingExitNotice::query()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'date' => '2026-11-09']))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('tells the person by WhatsApp the day with no exit, whose button opens their week to ask for the correction', function (): void {
    $claim = claimMissingExit($this);

    app()->call([new SendMissingExit($this->tenant->id, $claim->id), 'handle']);

    expect(whatsAppNotices())->toBe([['attendance_missing_exit_v1', $this->ana->id, ['lunes 9 de noviembre', 'Autopartes Demo']]])
        ->and(SentNotice::query()->sole()->route_name)->toBe('attendance.device.week.show')
        ->and(SentNotice::query()->sole()->subject_id)->toBe($claim->id);
    Notification::assertSentOnDemand(PortalNoticeMessage::class);
    Notification::assertSentOnDemandTimes(MissingExit::class, 0);
});

it('mails who has no mobile, as usted, the day with no exit and where to ask for the correction', function (): void {
    $this->ana->update(['mobile' => null]);
    $claim = claimMissingExit($this);
    Log::spy();

    app()->call([new SendMissingExit($this->tenant->id, $claim->id), 'handle']);

    expect(whatsAppNotices())->toBe([]);
    Notification::assertSentOnDemand(MissingExit::class, function (MissingExit $notification, array $channels, object $notifiable): bool {
        $mail = $notification->toMail($notifiable);

        return $notifiable->routes['mail'] === 'ana@autopartes.test' && $channels === ['mail']
            && $mail->subject === 'No quedó registrada su salida del lunes 9 de noviembre'
            && $mail->greeting === 'Hola, Ana Ruiz'
            && $mail->introLines === ['No quedó registrada su salida del lunes 9 de noviembre en Autopartes Demo. Si salió, puede pedir la corrección en su semana, en su portal.']
            && $mail->actionText === 'Pedir corrección'
            && $mail->actionUrl === route('attendance.device.week.show', 'autopartes');
    });
    Log::shouldHaveReceived('info')->withArgs(fn (string $message, array $context = []): bool => $message === 'attendance.missing_exit_mailed' && $context === ['notice_id' => $claim->id]);
});

it('tells nobody who left, of an id that is no notice or in a company that may not use Asistencia', function (Closure $arrange): void {
    $id = $arrange($this, claimMissingExit($this));

    app()->call([new SendMissingExit($this->tenant->id, $id), 'handle']);
    app()->call([new SendMissingExit($this->tenant->id, $id, mailOnly: true), 'handle']);

    expect(whatsAppNotices())->toBe([]);
    Notification::assertNothingSent();
})->with([
    'the person left' => [function ($test, MissingExitNotice $claim): string {
        $test->ana->update(['deactivated_at' => now()]);

        return $claim->id;
    }],
    'an id that is no notice' => [fn () => 'not-a-notice'],
    'the company may not be used' => [function ($test, MissingExitNotice $claim): string {
        Tenant::query()->whereKey($test->tenant->id)->update(suspension());

        return $claim->id;
    }],
]);

it('mails the notice when its WhatsApp could not be delivered', function (): void {
    $claim = claimMissingExit($this);
    (new MailUndeliveredNotice)->handle(new PortalNoticeUndelivered($this->tenant->id, 'attendance_missing_exit_v1', $claim->id, $this->ana->id));

    Queue::assertPushed(SendMissingExit::class, fn (SendMissingExit $job): bool => $job->noticeId === $claim->id && $job->mailOnly);
    app()->call([new SendMissingExit($this->tenant->id, $claim->id, mailOnly: true), 'handle']);

    expect(whatsAppNotices())->toBe([]);
    Notification::assertSentOnDemandTimes(MissingExit::class, 1);
});
