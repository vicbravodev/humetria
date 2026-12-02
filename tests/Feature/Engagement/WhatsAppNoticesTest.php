<?php

declare(strict_types=1);

use App\Modules\Engagement\Jobs\SendFeedbackPublished;
use App\Modules\Engagement\Models\Invitation;
use App\Modules\Engagement\Notifications\FeedbackPublished;
use App\Modules\Organization\Models\Employee;
use App\Modules\WorkerAccess\Models\SentNotice;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

mutates(SendFeedbackPublished::class);

/*
 * What the company will do about the survey reaches everyone invited by mail, as always, and whoever the company reaches by
 * WhatsApp also by a notice with no detail whose button opens the climate page (decision 1). A WhatsApp that fails asks nothing more.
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

it('tells who has a mobile by WhatsApp too, with no detail, and mails everyone, as always', function (): void {
    app()->call([new SendFeedbackPublished($this->survey->id), 'handle']);

    expect(whatsAppNotices())->toBe([['engagement_feedback_v1', $this->ana->id, ['Autopartes Demo']]])
        ->and(SentNotice::query()->sole()->route_name)->toBe('portal.climate.show')
        ->and(SentNotice::query()->sole()->subject_id)->toBe($this->survey->id);
    Notification::assertSentOnDemandTimes(FeedbackPublished::class, 2);
    foreach (['ana@autopartes.test', 'beto@autopartes.test'] as $address) {
        Notification::assertSentOnDemand(FeedbackPublished::class, fn (FeedbackPublished $mail, array $channels, object $notifiable): bool => $notifiable->routes['mail'] === $address
            && $mail->toMail($notifiable)->actionUrl === route('portal.climate.show', 'autopartes'));
    }
});

it('mails nobody who left', function (): void {
    $this->ana->update(['deactivated_at' => now()]);

    app()->call([new SendFeedbackPublished($this->survey->id), 'handle']);

    expect(whatsAppNotices())->toBe([]);
    Notification::assertSentOnDemandTimes(FeedbackPublished::class, 1);
    Notification::assertSentOnDemand(FeedbackPublished::class, fn (FeedbackPublished $mail, array $channels, object $notifiable): bool => $notifiable->routes['mail'] === 'beto@autopartes.test');
});

it('a failed WhatsApp mails nothing more: the mail already went', function (): void {
    app()->call([new SendFeedbackPublished($this->survey->id), 'handle']);
    failWhatsAppNotices();

    Queue::assertNotPushed(SendFeedbackPublished::class);
    Notification::assertSentOnDemandTimes(FeedbackPublished::class, 2);
});
