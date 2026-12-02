<?php

declare(strict_types=1);

namespace App\Modules\Engagement\Jobs;

use App\Modules\Engagement\Models\Invitation;
use App\Modules\Engagement\Models\Survey;
use App\Modules\Engagement\Notifications\FeedbackPublished;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\WorkerAccess\Contracts\PortalNotices;
use App\Modules\WorkerAccess\Contracts\WorkerLinks;
use App\Modules\WorkerAccess\Data\PortalNotice;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;

/**
 * Tells everyone who was invited to the survey, and is still active, that the company published what it will do about it, by
 * email the address of the climate page (no credential: they enter first; the same for everyone) and, when the company reaches
 * them there, also by WhatsApp a notice with no detail whose button opens it (decision 1). It runs in the company that queued
 * it. Only the survey's id travels. Publishing happens once, so this is queued once, and it is tried once (the default
 * supervisor's `tries` is 1): a worker that dies halfway leaves the rest untold rather than paying a second WhatsApp to whoever
 * already got one. A WhatsApp that fails asks nothing more: the mail already went.
 */
final class SendFeedbackPublished implements ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;

    private const int BLOCK = 100; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** Its WhatsApp template, as registered in Messaging. */
    public const string TEMPLATE = 'engagement_feedback_v1';

    public function __construct(public readonly string $surveyId) {}

    public function handle(Roster $roster, WorkerLinks $links, Companies $companies, PortalNotices $notices): void
    {
        $survey = Survey::query()->find($this->surveyId);
        $company = $companies->current();

        if ($survey === null || $survey->results_published_at === null || $company->stopped($survey->kind->value)) {
            return;
        }

        $url = $links->to('portal.climate.show');

        Invitation::query()->where('survey_id', $survey->id)->where('cancelled', false)->orderBy('id')->toBase()->select('employee_id')
            ->chunk(self::BLOCK, function ($block) use ($roster, $url, $company, $notices, $survey): void {
                $ids = array_values($block->map(fn (object $row): string => is_string($row->employee_id) ? $row->employee_id : '')->filter()->all());

                foreach ($roster->findMany($ids) as $person) {
                    if (! $person->active) {
                        continue;
                    }

                    if (($person->email ?? '') !== '') {
                        Notification::route('mail', $person->email)->notify(new FeedbackPublished($url, $person->name, $company));
                    }

                    $notices->send(new PortalNotice(self::TEMPLATE, $person->id, 'portal.climate.show', [$company->tradeName], $survey->id));
                }
            });
    }
}
