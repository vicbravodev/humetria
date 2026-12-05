<?php

declare(strict_types=1);

use App\Modules\Attendance\Actions\DecideOvertime;
use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Enums\OvertimeVerdict;
use App\Modules\Attendance\Events\OvertimeAnswerSent;
use App\Modules\Attendance\Jobs\SendOvertimeAnswer;
use App\Modules\Attendance\Listeners\TellOvertimeAnswer;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\AttendancePolicy;
use App\Modules\Attendance\Models\AttendanceSchedule;
use App\Modules\Attendance\Notifications\OvertimeAnswered;
use App\Modules\Notifications\Enums\PushKind;
use App\Modules\Notifications\Jobs\DeliverPush;
use App\Modules\Notifications\Models\PushSubscription;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\WorkerAccess\Models\SentNotice;
use App\Modules\WorkerAccess\Notifications\PortalNoticeMessage;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Minishlink\WebPush\VAPID;

mutates(TellOvertimeAnswer::class, SendOvertimeAnswer::class, OvertimeAnswered::class);

/*
 * RH left days with overtime of a person «No autorizado» (criterio 2.10): the person is told, like a correction answered, once
 * however many days or requests (the notice waits five minutes and a person has one waiting), by mail, by WhatsApp when the
 * company reaches them there and the template is approved, and by push. Never the reason, the day or the decision: that is
 * read in their week. Authorizing tells nobody.
 */

beforeEach(function (): void {
    // Wednesday 11 November 2026, 12:00 in Mexico City: the week of 2 November is over.
    $this->travelTo(CarbonImmutable::parse('2026-11-11 18:00:00', 'UTC'));
    workIn($this->tenant = whatsAppFirstCompany(['trade_name' => 'Autopartes Demo', 'slug' => 'autopartes']));
    $this->policy = AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'overtime_requires_authorization' => true]);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create(['timezone' => 'America/Mexico_City']);
    $this->ana = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'name' => 'Ana Ruiz', 'email' => 'ana@autopartes.test', 'mobile' => '+528186875767']);
    AttendanceSchedule::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);

    foreach (['2026-11-02', '2026-11-03', '2026-11-04'] as $date) {
        overtimeNoticeWorked($this->ana, $date);
    }

    $this->hr = memberOf($this->tenant, TenantRole::Hr);
    $keys = VAPID::createVapidKeys();
    config(['services.vapid' => ['public_key' => $keys['publicKey'], 'private_key' => $keys['privateKey'], 'subject' => 'mailto:soporte@humetria.com']]);
    PushSubscription::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    Notification::fake();
    Queue::fake();
});

/** A day of `$person` from 09:00 to 18:00 (local), with no break: an hour of overtime over the schedule of eight. */
function overtimeNoticeWorked(Employee $person, string $date): void
{
    foreach ([[MarkType::Start, '09:00'], [MarkType::End, '18:00']] as [$type, $time]) {
        AttendanceMark::factory()->create([
            'tenant_id' => $person->tenant_id, 'employee_id' => $person->id, 'work_center_id' => $person->work_center_id,
            'type' => $type, 'marked_at' => CarbonImmutable::parse("{$date} {$time}", 'America/Mexico_City')->utc(),
        ]);
    }
}

/**
 * RH decides these days of `$person` in one request.
 *
 * @param  list<string>  $dates
 */
function overtimeNoticeDecide(Employee $person, array $dates, OvertimeVerdict $verdict = OvertimeVerdict::NotAuthorized): void
{
    $days = array_map(fn (string $date): array => ['employee_id' => $person->id, 'date' => $date, 'minutes' => 60], $dates);
    $outcome = resolve(DecideOvertime::class)->handle($days, $verdict, 'Sin autorización del supervisor.', test()->hr->id);

    expect($outcome->decided)->toBe(count($dates));
}

/** Runs every notice queued so far, as the worker would five minutes later. */
function overtimeNoticeRun(): void
{
    foreach (Queue::pushed(SendOvertimeAnswer::class) as $job) {
        app()->call([$job, 'handle']);
    }
}

function overtimeNoticeTemplateApproved(): void
{
    config(['whatsapp.templates.enabled' => [...config()->array('whatsapp.templates.enabled'), SendOvertimeAnswer::TEMPLATE]]);
}

it('queues one notice for the person five minutes later, after the commit, the only one waiting for them, with two more tries after a mail hiccup', function (): void {
    overtimeNoticeDecide($this->ana, ['2026-11-02', '2026-11-03']);

    Queue::assertPushedTimes(SendOvertimeAnswer::class, 1);
    Queue::assertPushed(SendOvertimeAnswer::class, fn (SendOvertimeAnswer $job): bool => $job->tenantId === $this->tenant->id && $job->employeeId === $this->ana->id
        && $job->delay === 300 && $job->uniqueId() === "{$this->tenant->id}:{$this->ana->id}" && $job->uniqueFor === 600
        && $job instanceof ShouldBeUniqueUntilProcessing && $job instanceof ShouldQueueAfterCommit && $job->tries === 3 && $job->backoff === [60, 300]);
});

it('tells nobody when RH authorizes', function (): void {
    overtimeNoticeDecide($this->ana, ['2026-11-02', '2026-11-03'], OvertimeVerdict::Authorized);

    Queue::assertNotPushed(SendOvertimeAnswer::class);
});

it('tells the person once, one mail and one push, when RH leaves days not authorized in two requests in a row', function (): void {
    overtimeNoticeDecide($this->ana, ['2026-11-02']);
    overtimeNoticeDecide($this->ana, ['2026-11-03', '2026-11-04']);

    overtimeNoticeRun();

    Notification::assertSentOnDemandTimes(OvertimeAnswered::class, 1);
    Queue::assertPushedTimes(DeliverPush::class, 1);
    Queue::assertPushed(DeliverPush::class, fn (DeliverPush $job): bool => $job->kind === PushKind::OvertimeReviewed);
});

it('mails, as usted, that RH reviewed their overtime and where to see it, with no reason, day or decision, while the WhatsApp waits for Meta', function (): void {
    overtimeNoticeDecide($this->ana, ['2026-11-02']);
    Log::spy();

    overtimeNoticeRun();

    expect(whatsAppNotices())->toBe([]);
    Notification::assertSentOnDemand(OvertimeAnswered::class, function (OvertimeAnswered $notification, array $channels, object $notifiable): bool {
        $mail = $notification->toMail($notifiable);
        $html = mb_strtolower((string) $mail->render());

        return $notifiable->routes['mail'] === 'ana@autopartes.test' && $channels === ['mail']
            && $mail->subject === 'Autopartes Demo revisó sus horas extra'
            && $mail->greeting === 'Hola, Ana Ruiz'
            && $mail->introLines === ['Autopartes Demo revisó horas extra de su registro de asistencia. Puede ver la respuesta en su semana, en su portal.']
            && $mail->actionText === 'Ver mi semana'
            && $mail->actionUrl === route('attendance.device.week.show', 'autopartes')
            && ! str_contains($html, 'supervisor') && ! str_contains($html, 'autoriz') && ! str_contains($html, 'noviembre') && ! str_contains($html, '2026-11-02');
    });
    Log::shouldHaveReceived('info')->withArgs(fn (string $message, array $context = []): bool => $message === 'attendance.overtime_answer_mailed' && $context === ['employee_id' => $this->ana->id]);
});

it('tells the person by WhatsApp once Meta approves the template, with no detail, whose button opens their week', function (): void {
    overtimeNoticeTemplateApproved();
    overtimeNoticeDecide($this->ana, ['2026-11-02']);

    overtimeNoticeRun();

    expect(whatsAppNotices())->toBe([['attendance_overtime_v1', $this->ana->id, ['Autopartes Demo']]])
        ->and(SentNotice::query()->sole()->route_name)->toBe('attendance.device.week.show')
        ->and(SentNotice::query()->sole()->subject_id)->toBe($this->ana->id);
    Notification::assertSentOnDemand(PortalNoticeMessage::class);
    Notification::assertSentOnDemandTimes(OvertimeAnswered::class, 1);
});

it('tells nothing when, by the time it runs, no day of the person is left not authorized', function (Closure $arrange): void {
    overtimeNoticeTemplateApproved();
    overtimeNoticeDecide($this->ana, ['2026-11-02']);
    Event::fake([OvertimeAnswerSent::class]);
    $arrange($this);

    overtimeNoticeRun();

    expect(whatsAppNotices())->toBe([]);
    Notification::assertNothingSent();
    Event::assertNotDispatched(OvertimeAnswerSent::class);
})->with([
    'RH authorized it since' => [fn ($test) => overtimeNoticeDecide($test->ana, ['2026-11-02'], OvertimeVerdict::Authorized)],
    'their base center no longer asks to authorize' => [fn ($test) => $test->policy->update(['overtime_requires_authorization' => false])],
]);

it('tells nobody who left or in a company that may not use Asistencia, not even by push', function (Closure $arrange): void {
    overtimeNoticeTemplateApproved();
    overtimeNoticeDecide($this->ana, ['2026-11-02']);
    $arrange($this);

    overtimeNoticeRun();

    expect(whatsAppNotices())->toBe([]);
    Notification::assertNothingSent();
    Queue::assertNotPushed(DeliverPush::class);
})->with([
    'the person left' => [fn ($test) => $test->ana->update(['deactivated_at' => now()])],
    'the company may not be used' => [fn ($test) => Tenant::query()->whereKey($test->tenant->id)->update(suspension())],
]);

it('mails nobody who has no address and sends no WhatsApp to who has no mobile, but their phone still gets the push', function (): void {
    overtimeNoticeTemplateApproved();
    $this->ana->update(['email' => null, 'mobile' => null]);
    overtimeNoticeDecide($this->ana, ['2026-11-02']);

    overtimeNoticeRun();

    expect(whatsAppNotices())->toBe([]);
    Notification::assertNothingSent();
    Queue::assertPushedTimes(DeliverPush::class, 1);
});
