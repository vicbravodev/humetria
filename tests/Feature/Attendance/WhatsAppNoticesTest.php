<?php

declare(strict_types=1);

use App\Modules\Attendance\Enums\CorrectionStatus;
use App\Modules\Attendance\Events\CorrectionResolved;
use App\Modules\Attendance\Jobs\SendCorrectionAnswer;
use App\Modules\Attendance\Listeners\MailUndeliveredNotice;
use App\Modules\Attendance\Listeners\TellCorrectionAnswer;
use App\Modules\Attendance\Models\CorrectionRequest;
use App\Modules\Attendance\Notifications\CorrectionAnswered;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\WorkerAccess\Events\PortalNoticeUndelivered;
use App\Modules\WorkerAccess\Models\SentNotice;
use App\Modules\WorkerAccess\Notifications\PortalNoticeMessage;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

mutates(SendCorrectionAnswer::class, TellCorrectionAnswer::class, MailUndeliveredNotice::class, CorrectionAnswered::class);

/*
 * RH answered a person's request to correct their record: besides the push, they are told through the channel the company put
 * first for them: by WhatsApp a notice with no detail whose button opens their week, by mail an email that says only that it was
 * answered (never the reason, the note or a time). A WhatsApp that fails becomes the email.
 */

beforeEach(function (): void {
    workIn($this->tenant = whatsAppFirstCompany(['trade_name' => 'Autopartes Demo', 'slug' => 'autopartes']));
    $this->ana = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Ana Ruiz', 'email' => 'ana@autopartes.test', 'mobile' => '+528186875767']);
    $this->request = CorrectionRequest::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'status' => CorrectionStatus::Rejected, 'note' => 'No coincide con el registro', 'resolved_at' => now(), 'resolved_by' => memberOf($this->tenant, App\Modules\Tenancy\Enums\TenantRole::Hr)->id]);
    Notification::fake();
    Queue::fake();
});

it('queues the notice in the company once RH answers the request, after the commit, with two more tries after a mail hiccup', function (): void {
    resolve(TellCorrectionAnswer::class)->handle(new CorrectionResolved($this->request->id, $this->ana->id, false));

    Queue::assertPushed(SendCorrectionAnswer::class, fn (SendCorrectionAnswer $job): bool => $job->tenantId === $this->tenant->id && $job->requestId === $this->request->id && ! $job->mailOnly
        && $job instanceof Illuminate\Contracts\Queue\ShouldQueueAfterCommit && $job->tries === 3 && $job->backoff === [60, 300]);
});

it('tells the person their request was answered by WhatsApp, with no detail, whose button opens their week', function (): void {
    app()->call([new SendCorrectionAnswer($this->tenant->id, $this->request->id), 'handle']);

    expect(whatsAppNotices())->toBe([['attendance_correction_v1', $this->ana->id, ['Autopartes Demo']]])
        ->and(SentNotice::query()->sole()->route_name)->toBe('attendance.device.week.show')
        ->and(SentNotice::query()->sole()->subject_id)->toBe($this->request->id);
    Notification::assertSentOnDemand(PortalNoticeMessage::class);
    Notification::assertSentOnDemandTimes(CorrectionAnswered::class, 0);
});

it('mails who has no mobile, as usted, that it was answered and where to see it, with nothing of the request', function (): void {
    $this->ana->update(['mobile' => null]);
    Log::spy();

    app()->call([new SendCorrectionAnswer($this->tenant->id, $this->request->id), 'handle']);

    expect(whatsAppNotices())->toBe([]);
    Notification::assertSentOnDemand(CorrectionAnswered::class, function (CorrectionAnswered $notification, array $channels, object $notifiable): bool {
        $mail = $notification->toMail($notifiable);
        $html = (string) $mail->render();

        return $notifiable->routes['mail'] === 'ana@autopartes.test' && $channels === ['mail']
            && $mail->subject === 'Autopartes Demo respondió su solicitud de corrección'
            && $mail->greeting === 'Hola, Ana Ruiz'
            && $mail->introLines === ['Autopartes Demo respondió su solicitud de corrección de asistencia. Puede ver la respuesta en su semana, en su portal.']
            && $mail->actionText === 'Ver respuesta'
            && $mail->actionUrl === route('attendance.device.week.show', 'autopartes')
            && ! str_contains($html, 'No coincide') && ! str_contains($html, 'Olvidé') && ! str_contains($html, 'rechaz') && ! str_contains($html, 'aprob');
    });
    Log::shouldHaveReceived('info')->withArgs(fn (string $message, array $context = []): bool => $message === 'attendance.correction_answer_mailed' && $context === ['request_id' => $this->request->id]);
});

it('tells nobody of a request still pending, a person who left or a company that may not use Asistencia', function (Closure $arrange): void {
    $arrange($this);

    app()->call([new SendCorrectionAnswer($this->tenant->id, $this->request->id), 'handle']);
    app()->call([new SendCorrectionAnswer($this->tenant->id, $this->request->id, mailOnly: true), 'handle']);

    expect(whatsAppNotices())->toBe([]);
    Notification::assertNothingSent();
})->with([
    'the request is pending' => [fn ($test) => $test->request->update(['status' => CorrectionStatus::Pending, 'note' => null, 'resolved_at' => null, 'resolved_by' => null])],
    'the person left' => [fn ($test) => $test->ana->update(['deactivated_at' => now()])],
    'the company may not be used' => [fn ($test) => Tenant::query()->whereKey($test->tenant->id)->update(suspension())],
]);

it('mails the answer when its WhatsApp could not be delivered', function (): void {
    (new MailUndeliveredNotice)->handle(new PortalNoticeUndelivered($this->tenant->id, 'attendance_correction_v1', $this->request->id, $this->ana->id));

    Queue::assertPushed(SendCorrectionAnswer::class, fn (SendCorrectionAnswer $job): bool => $job->tenantId === $this->tenant->id && $job->requestId === $this->request->id && $job->mailOnly);
    app()->call([new SendCorrectionAnswer($this->tenant->id, $this->request->id, mailOnly: true), 'handle']);

    expect(whatsAppNotices())->toBe([]);
    Notification::assertSentOnDemandTimes(CorrectionAnswered::class, 1);
});

it('leaves the notices of other modules to them', function (): void {
    (new MailUndeliveredNotice)->handle(new PortalNoticeUndelivered($this->tenant->id, 'leave_decision_v1', $this->request->id, $this->ana->id));

    Queue::assertNothingPushed();
});
