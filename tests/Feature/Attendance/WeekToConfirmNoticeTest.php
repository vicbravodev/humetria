<?php

declare(strict_types=1);

use App\Modules\Attendance\Actions\CloseDays;
use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Enums\WeekStatus;
use App\Modules\Attendance\Jobs\SendWeekToConfirm;
use App\Modules\Attendance\Listeners\MailUndeliveredNotice;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\WeeklyConfirmation;
use App\Modules\Attendance\Notifications\WeekToConfirm;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\WorkerAccess\Events\PortalNoticeUndelivered;
use App\Modules\WorkerAccess\Models\SentNotice;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use App\Modules\WorkerAccess\Notifications\PortalNoticeMessage;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

mutates(SendWeekToConfirm::class, WeekToConfirm::class);

/*
 * The nightly close leaves a week pending for each person with marks in it: the person is told once, through the channel the
 * company puts first for them, that it is ready to confirm. A person who left keeps their last week, but is not told.
 */

beforeEach(function (): void {
    // Wednesday 11 November 2026, 00:15 in Mexico City: the week of 2 November is over.
    $this->travelTo(CarbonImmutable::parse('2026-11-11 06:15:00', 'UTC'));
    workIn($this->tenant = whatsAppFirstCompany(['trade_name' => 'Autopartes Demo', 'slug' => 'autopartes']));
    $this->center = WorkCenter::factory()->for($this->tenant)->create();
    $this->ana = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id, 'name' => 'Ana Ruiz', 'email' => 'ana@autopartes.test', 'mobile' => '+528186875767']);
    foreach ([[MarkType::Start, '2026-11-03 09:00'], [MarkType::End, '2026-11-03 17:00']] as [$type, $local]) {
        AttendanceMark::factory()->create([
            'tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $this->center->id,
            'type' => $type, 'marked_at' => CarbonImmutable::parse($local, 'America/Mexico_City')->utc(),
        ]);
    }
    Notification::fake();
    Queue::fake();
});

function openAnaWeek(object $test): WeeklyConfirmation
{
    resolve(CloseDays::class)->center($test->tenant->id, $test->center->id);

    return WeeklyConfirmation::query()->sole();
}

it('queues one notice for the week it opens, after the commit, with two more tries after a mail hiccup, and none when it runs again', function (): void {
    $week = openAnaWeek($this);
    resolve(CloseDays::class)->center($this->tenant->id, $this->center->id);

    Queue::assertPushedTimes(SendWeekToConfirm::class, 1);
    Queue::assertPushed(SendWeekToConfirm::class, fn (SendWeekToConfirm $job): bool => $job->tenantId === $this->tenant->id && $job->confirmationId === $week->id && ! $job->mailOnly
        && $job instanceof Illuminate\Contracts\Queue\ShouldQueueAfterCommit && $job->tries === 3 && $job->backoff === [60, 300]);
});

it('holds the notice of the nightly close until 8 in the morning of the center: no message at midnight', function (): void {
    openAnaWeek($this);
    resolve(CloseDays::class)->center($this->tenant->id, $this->center->id);

    Queue::assertPushed(SendWeekToConfirm::class, fn (SendWeekToConfirm $job): bool => $job->delay instanceof DateTimeInterface && $job->delay->getTimestamp() === CarbonImmutable::parse('2026-11-11 08:00:00', 'America/Mexico_City')->getTimestamp());
});

it('does not queue a notice for the last week of a person who left: it still opens', function (): void {
    $this->ana->update(['deactivated_at' => now()]);

    openAnaWeek($this);

    Queue::assertNotPushed(SendWeekToConfirm::class);
});

it('tells the person by WhatsApp their week is ready to confirm, whose button opens it', function (): void {
    $week = openAnaWeek($this);

    app()->call([new SendWeekToConfirm($this->tenant->id, $week->id), 'handle']);

    expect(whatsAppNotices())->toBe([['attendance_week_to_confirm_v1', $this->ana->id, ['Autopartes Demo']]])
        ->and(SentNotice::query()->sole()->route_name)->toBe('attendance.device.week.show')
        ->and(SentNotice::query()->sole()->subject_id)->toBe($week->id);
    Notification::assertSentOnDemand(PortalNoticeMessage::class);
    Notification::assertSentOnDemandTimes(WeekToConfirm::class, 0);
});

it('mails who has no mobile, as usted, that their week is ready to confirm and where', function (): void {
    $this->ana->update(['mobile' => null]);
    $week = openAnaWeek($this);
    Log::spy();

    app()->call([new SendWeekToConfirm($this->tenant->id, $week->id), 'handle']);

    expect(whatsAppNotices())->toBe([]);
    Notification::assertSentOnDemand(WeekToConfirm::class, function (WeekToConfirm $notification, array $channels, object $notifiable): bool {
        $mail = $notification->toMail($notifiable);

        return $notifiable->routes['mail'] === 'ana@autopartes.test' && $channels === ['mail']
            && $mail->subject === 'Su semana de asistencia está lista para confirmar'
            && $mail->greeting === 'Hola, Ana Ruiz'
            && $mail->introLines === ['Su semana de asistencia en Autopartes Demo está lista para que la confirme. Puede revisarla en su portal.']
            && $mail->actionText === 'Confirmar semana'
            && $mail->actionUrl === route('attendance.device.week.show', 'autopartes');
    });
    Log::shouldHaveReceived('info')->withArgs(fn (string $message, array $context = []): bool => $message === 'attendance.week_to_confirm_mailed' && $context === ['confirmation_id' => $week->id]);
});

it('tells nobody of a week answered since, a person who left, an id that is no week or a company that may not use Asistencia', function (Closure $arrange): void {
    $id = $arrange($this, openAnaWeek($this));

    app()->call([new SendWeekToConfirm($this->tenant->id, $id), 'handle']);
    app()->call([new SendWeekToConfirm($this->tenant->id, $id, mailOnly: true), 'handle']);

    expect(whatsAppNotices())->toBe([]);
    Notification::assertNothingSent();
})->with([
    'the person confirmed it' => [function ($test, WeeklyConfirmation $week): string {
        $week->update(['status' => WeekStatus::Confirmed, 'confirmed_at' => now(), 'digest' => hash('sha256', ''),
            'credential_id' => WorkerCredential::factory()->create(['tenant_id' => $test->tenant->id, 'employee_id' => $test->ana->id])->id]);

        return $week->id;
    }],
    'the person left' => [function ($test, WeeklyConfirmation $week): string {
        $test->ana->update(['deactivated_at' => now()]);

        return $week->id;
    }],
    'an id that is no week' => [fn () => 'not-a-week'],
    'the company may not be used' => [function ($test, WeeklyConfirmation $week): string {
        Tenant::query()->whereKey($test->tenant->id)->update(suspension());

        return $week->id;
    }],
]);

it('mails the notice when its WhatsApp could not be delivered', function (): void {
    $week = openAnaWeek($this);
    (new MailUndeliveredNotice)->handle(new PortalNoticeUndelivered($this->tenant->id, 'attendance_week_to_confirm_v1', $week->id, $this->ana->id));

    Queue::assertPushed(SendWeekToConfirm::class, fn (SendWeekToConfirm $job): bool => $job->confirmationId === $week->id && $job->mailOnly);
    app()->call([new SendWeekToConfirm($this->tenant->id, $week->id, mailOnly: true), 'handle']);

    expect(whatsAppNotices())->toBe([]);
    Notification::assertSentOnDemandTimes(WeekToConfirm::class, 1);
});
