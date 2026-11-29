<?php

declare(strict_types=1);

namespace App\Modules\Engagement\Jobs;

use App\Modules\Engagement\Models\Invitation;
use App\Modules\Engagement\Models\Survey;
use App\Modules\Engagement\Notifications\FeedbackPublished;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\WorkerAccess\Contracts\WorkerLinks;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;

/**
 * The email of what the company will do about the survey, to the one person whose WhatsApp could not be delivered (rule 9 of the
 * WhatsApp design). It enters the company itself: the failure that asks for it comes from no company. Read again when it runs:
 * nothing goes once the results are withdrawn, the invitation was cancelled, the person left or has no email, or the company may
 * not be used.
 */
final class MailFeedbackPublished implements ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;

    /** One email read from the database when it runs: a retry sends it once, after a mail server's hiccup. */
    public int $tries = 3; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** @var list<int> Seconds before the second and the third try. */
    public array $backoff = [60, 300]; // @pest-mutate-ignore: DecrementInteger,IncrementInteger,RemoveArrayItem

    public function __construct(public readonly string $tenantId, public readonly string $surveyId, public readonly string $employeeId) {}

    public function handle(Companies $companies, Roster $roster, WorkerLinks $links): void
    {
        $company = $companies->enter($this->tenantId);
        $survey = Survey::query()->find($this->surveyId, ['id', 'kind', 'results_published_at']);

        if ($survey === null || $survey->results_published_at === null || $company->stopped($survey->kind->value)
            || ! Invitation::query()->where('survey_id', $survey->id)->where('employee_id', $this->employeeId)->where('cancelled', false)->exists()) {
            return;
        }

        $person = $roster->find($this->employeeId);

        if ($person !== null && $person->active && ($person->email ?? '') !== '') {
            Notification::route('mail', $person->email)->notify(new FeedbackPublished($links->to('portal.climate.show'), $person->name, $company));
        }
    }
}
