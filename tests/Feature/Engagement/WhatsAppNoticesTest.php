<?php

declare(strict_types=1);

use App\Modules\Engagement\Jobs\MailFeedbackPublished;
use App\Modules\Engagement\Jobs\SendFeedbackPublished;
use App\Modules\Engagement\Listeners\MailUndeliveredNotice;
use App\Modules\Engagement\Models\Invitation;
use App\Modules\Engagement\Notifications\FeedbackPublished;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\WorkerAccess\Events\PortalNoticeUndelivered;
use App\Modules\WorkerAccess\Models\SentNotice;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

mutates(SendFeedbackPublished::class, MailFeedbackPublished::class, MailUndeliveredNotice::class);

/*
 * What the company will do about the survey reaches everyone invited through the channel the company put first for each: by
 * WhatsApp, a notice with no detail whose button opens the climate page; by mail, the email as always. A WhatsApp that fails
 * becomes the email of that one person.
 */

beforeEach(function (): void {
    workIn($this->tenant = whatsAppFirstCompany(['trade_name' => 'Autopartes Demo', 'slug' => 'autopartes']));
    $this->survey = climateResultsSurvey($this->tenant, 6);
    $this->survey->update(['results_published_at' => now()]);
    $this->ana = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'email' => 'ana@autopartes.test', 'mobile' => '+528186875767']);
    $this->beto = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'email' => 'beto@autopartes.test', 'mobile' => null]);
    foreach ([$this->ana, $this->beto] as $person) {
        Invitation::factory()->create(['tenant_id' => $this->tenant->id, 'survey_id' => $this->survey->id, 'employee_id' => $person->id]);
    }
    Notification::fake();
    Queue::fake();
});

it('tells who has a mobile by WhatsApp, with no detail, and mails who has none, as always', function (): void {
    app()->call([new SendFeedbackPublished($this->survey->id), 'handle']);

    expect(whatsAppNotices())->toBe([['engagement_feedback_v1', $this->ana->id, ['Autopartes Demo']]])
        ->and(SentNotice::query()->sole()->route_name)->toBe('portal.climate.show')
        ->and(SentNotice::query()->sole()->subject_id)->toBe($this->survey->id);
    Notification::assertSentOnDemandTimes(FeedbackPublished::class, 1);
    Notification::assertSentOnDemand(FeedbackPublished::class, fn (FeedbackPublished $mail, array $channels, object $notifiable): bool => $notifiable->routes['mail'] === 'beto@autopartes.test');
});

it('mails only the person whose WhatsApp could not be delivered, in their company whatever the current one is', function (): void {
    (new MailUndeliveredNotice)->handle(new PortalNoticeUndelivered($this->tenant->id, 'engagement_feedback_v1', $this->survey->id, $this->ana->id));

    Queue::assertPushed(MailFeedbackPublished::class, fn (MailFeedbackPublished $job): bool => $job->tenantId === $this->tenant->id && $job->surveyId === $this->survey->id && $job->employeeId === $this->ana->id);
    workIn(Tenant::factory()->create());
    app()->call([new MailFeedbackPublished($this->tenant->id, $this->survey->id, $this->ana->id), 'handle']);

    expect(SentNotice::query()->withoutGlobalScope('tenant')->count())->toBe(0);
    Notification::assertSentOnDemandTimes(FeedbackPublished::class, 1);
    Notification::assertSentOnDemand(FeedbackPublished::class, fn (FeedbackPublished $mail, array $channels, object $notifiable): bool => $notifiable->routes['mail'] === 'ana@autopartes.test'
        && $mail->toMail($notifiable)->actionUrl === route('portal.climate.show', 'autopartes'));
});

it('mails nobody when the invitation was cancelled, the person left or the results were withdrawn', function (Closure $arrange): void {
    $arrange($this);

    app()->call([new MailFeedbackPublished($this->tenant->id, $this->survey->id, $this->ana->id), 'handle']);

    Notification::assertNothingSent();
})->with([
    'the invitation was cancelled' => [fn ($test) => Invitation::query()->where('employee_id', $test->ana->id)->update(['cancelled' => true])],
    'the person left' => [fn ($test) => $test->ana->update(['deactivated_at' => now()])],
    'the results are not published' => [fn ($test) => $test->survey->update(['results_published_at' => null])],
    'the company may not be used' => [fn ($test) => Tenant::query()->whereKey($test->tenant->id)->update(suspension())],
]);

it('retries the email of one person after a mail hiccup', function (): void {
    $job = new MailFeedbackPublished($this->tenant->id, $this->survey->id, $this->ana->id);

    expect($job->tries)->toBe(3)->and($job->backoff)->toBe([60, 300]);
});

it('leaves the notices of other modules to them', function (): void {
    (new MailUndeliveredNotice)->handle(new PortalNoticeUndelivered($this->tenant->id, 'leave_decision_v1', $this->survey->id, $this->ana->id));

    Queue::assertNothingPushed();
});
