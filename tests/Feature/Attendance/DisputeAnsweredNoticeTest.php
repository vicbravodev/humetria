<?php

declare(strict_types=1);

use App\Modules\Attendance\Actions\ResolveDispute;
use App\Modules\Attendance\Enums\WeekStatus;
use App\Modules\Attendance\Jobs\SendDisputeAnswer;
use App\Modules\Attendance\Listeners\MailUndeliveredNotice;
use App\Modules\Attendance\Models\WeeklyConfirmation;
use App\Modules\Attendance\Notifications\DisputeAnswered;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\WorkerAccess\Events\PortalNoticeUndelivered;
use App\Modules\WorkerAccess\Models\SentNotice;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use App\Modules\WorkerAccess\Notifications\PortalNoticeMessage;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

mutates(SendDisputeAnswer::class, DisputeAnswered::class);

/*
 * RH resolved a person's dispute of their week: the person is told through the channel the company puts first for them that it
 * was answered, and nothing of the reason or the note; their week, where they read it, confirms or disputes again.
 */

beforeEach(function (): void {
    workIn($this->tenant = whatsAppFirstCompany(['trade_name' => 'Autopartes Demo', 'slug' => 'autopartes']));
    $this->ana = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Ana Ruiz', 'email' => 'ana@autopartes.test', 'mobile' => '+528186875767']);
    $this->hr = memberOf($this->tenant, TenantRole::Hr);
    $this->week = WeeklyConfirmation::factory()->disputed()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    Notification::fake();
    Queue::fake();
});

function resolveAnaDispute(object $test): WeeklyConfirmation
{
    return resolve(ResolveDispute::class)->handle($test->week->id, $test->hr->id, 'Revisamos el lector: salió a las 18:00.');
}

it('queues the notice in the company once RH resolves the dispute, after the commit, with two more tries after a mail hiccup', function (): void {
    resolveAnaDispute($this);

    Queue::assertPushed(SendDisputeAnswer::class, fn (SendDisputeAnswer $job): bool => $job->tenantId === $this->tenant->id && $job->confirmationId === $this->week->id && ! $job->mailOnly
        && $job instanceof Illuminate\Contracts\Queue\ShouldQueueAfterCommit && $job->tries === 3 && $job->backoff === [60, 300]);
});

it('tells the person by WhatsApp that their dispute was answered, with no detail, whose button opens their week', function (): void {
    resolveAnaDispute($this);

    app()->call([new SendDisputeAnswer($this->tenant->id, $this->week->id), 'handle']);

    expect(whatsAppNotices())->toBe([['attendance_dispute_answered_v1', $this->ana->id, ['Autopartes Demo']]])
        ->and(SentNotice::query()->sole()->route_name)->toBe('attendance.device.week.show')
        ->and(SentNotice::query()->sole()->subject_id)->toBe($this->week->id);
    Notification::assertSentOnDemand(PortalNoticeMessage::class);
    Notification::assertSentOnDemandTimes(DisputeAnswered::class, 0);
});

it('mails who has no mobile, as usted, that it was answered and where to see it, with nothing of the dispute', function (): void {
    $this->ana->update(['mobile' => null]);
    resolveAnaDispute($this);
    Log::spy();

    app()->call([new SendDisputeAnswer($this->tenant->id, $this->week->id), 'handle']);

    expect(whatsAppNotices())->toBe([]);
    Notification::assertSentOnDemand(DisputeAnswered::class, function (DisputeAnswered $notification, array $channels, object $notifiable): bool {
        $mail = $notification->toMail($notifiable);
        $html = (string) $mail->render();

        return $notifiable->routes['mail'] === 'ana@autopartes.test' && $channels === ['mail']
            && $mail->subject === 'Autopartes Demo respondió la objeción a su semana'
            && $mail->greeting === 'Hola, Ana Ruiz'
            && $mail->introLines === ['Autopartes Demo respondió la objeción que hizo a su semana de asistencia. Puede ver la respuesta en su semana, en su portal.']
            && $mail->actionText === 'Ver respuesta'
            && $mail->actionUrl === route('attendance.device.week.show', 'autopartes')
            && ! str_contains($html, 'lector') && ! str_contains($html, '18:00') && ! str_contains($html, '16:00');
    });
    Log::shouldHaveReceived('info')->withArgs(fn (string $message, array $context = []): bool => $message === 'attendance.dispute_answer_mailed' && $context === ['confirmation_id' => $this->week->id]);
});

it('tells nobody of a week still disputed, one confirmed since, a person who left or a company that may not use Asistencia', function (Closure $arrange): void {
    $arrange($this);

    app()->call([new SendDisputeAnswer($this->tenant->id, $this->week->id), 'handle']);
    app()->call([new SendDisputeAnswer($this->tenant->id, $this->week->id, mailOnly: true), 'handle']);

    expect(whatsAppNotices())->toBe([]);
    Notification::assertNothingSent();
})->with([
    'the dispute is not resolved' => [fn () => null],
    'a week never disputed' => [fn ($test) => $test->week->update(['status' => WeekStatus::Pending, 'disputed_at' => null, 'reason' => null, 'credential_id' => null, 'digest' => null])],
    'the person confirmed it since' => [function ($test): void {
        resolveAnaDispute($test);
        $test->week->refresh()->update(['status' => WeekStatus::Confirmed, 'confirmed_at' => now(), 'disputed_at' => null, 'reason' => null, ...WeeklyConfirmation::NO_RESOLUTION,
            'credential_id' => WorkerCredential::factory()->create(['tenant_id' => $test->tenant->id, 'employee_id' => $test->ana->id])->id, 'digest' => hash('sha256', '')]);
    }],
    'the person left' => [function ($test): void {
        resolveAnaDispute($test);
        $test->ana->update(['deactivated_at' => now()]);
    }],
    'the company may not be used' => [function ($test): void {
        resolveAnaDispute($test);
        Tenant::query()->whereKey($test->tenant->id)->update(suspension());
    }],
]);

it('finds nothing with an id that is no week', function (): void {
    app()->call([new SendDisputeAnswer($this->tenant->id, 'not-a-week'), 'handle']);

    Notification::assertNothingSent();
});

it('mails the answer when its WhatsApp could not be delivered', function (): void {
    resolveAnaDispute($this);
    (new MailUndeliveredNotice)->handle(new PortalNoticeUndelivered($this->tenant->id, 'attendance_dispute_answered_v1', $this->week->id, $this->ana->id));

    Queue::assertPushed(SendDisputeAnswer::class, fn (SendDisputeAnswer $job): bool => $job->confirmationId === $this->week->id && $job->mailOnly);
    app()->call([new SendDisputeAnswer($this->tenant->id, $this->week->id, mailOnly: true), 'handle']);

    expect(whatsAppNotices())->toBe([]);
    Notification::assertSentOnDemandTimes(DisputeAnswered::class, 1);
});
