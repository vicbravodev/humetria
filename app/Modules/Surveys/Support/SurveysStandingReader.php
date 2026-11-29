<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Support;

use App\Models\User;
use App\Modules\Surveys\Contracts\SurveysStanding;
use App\Modules\Surveys\Data\SurveysSummary;
use App\Modules\Surveys\Enums\ApplicationStatus;
use App\Modules\Surveys\Enums\EntryChannel;
use App\Modules\Surveys\Enums\SurveyMode;
use App\Modules\Surveys\Models\AnonymousResponse;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\IdentifiedResponse;
use App\Modules\Surveys\Models\Invitation;
use App\Modules\Surveys\Support\Results\Thresholds;
use Illuminate\Support\Collection;

/**
 * The standing of the surveys of the current company, over the ones `SurveyAccess` lets the person see. Answered counts as on
 * the panel: by roster, the invitations marked answered (against those not cancelled); by open link, the answers kept. When an
 * open link is among the open applications there is no whole to count against, so `invited` is 0 and only who answered is
 * told. The last closed is the one closed most recently (its `updated_at`: closing early keeps its last day).
 */
final readonly class SurveysStandingReader implements SurveysStanding
{
    public function __construct(private SurveyAccess $access) {}

    public function for(int $userId): SurveysSummary
    {
        $user = User::query()->find($userId);

        if ($user === null) {
            return new SurveysSummary(0, null, 0, 0, null);
        }

        $visible = $this->access->visible($user)->select('id');
        $open = Application::query()->whereIn('survey_id', $visible)->where('status', ApplicationStatus::Open)->orderBy('closes_on')->get(['id', 'entry', 'closes_on']);
        $roster = $open->every(fn (Application $application): bool => $application->entry === EntryChannel::Roster);
        $last = Application::query()->whereIn('survey_id', $visible)->where('status', ApplicationStatus::Closed)
            ->with('survey:id,mode')->latest('updated_at')->orderByDesc('id')->first(['id', 'survey_id', 'entry', 'min_group']);

        return new SurveysSummary(
            $open->count(),
            $open->first()?->closes_on,
            $roster ? Invitation::query()->whereIn('application_id', $open->modelKeys())->where('cancelled', false)->count() : 0,
            self::answered($open),
            $last === null ? null : self::reachedMinimum($last),
        );
    }

    /** @param Collection<int, Application> $applications */
    private static function answered(Collection $applications): int
    {
        $roster = $applications->filter(fn (Application $application): bool => $application->entry === EntryChannel::Roster)->pluck('id');
        $links = $applications->pluck('id')->diff($roster);

        return Invitation::query()->whereIn('application_id', $roster)->where('answered', true)->count()
            + AnonymousResponse::query()->whereIn('application_id', $links)->count()
            + IdentifiedResponse::query()->whereIn('application_id', $links)->count();
    }

    /** Whether its answers are enough to show results: the minimum it froze if anonymous, anyone at all if identified (as ResultsPage). */
    private static function reachedMinimum(Application $application): bool
    {
        $thresholds = $application->survey?->mode === SurveyMode::Identified ? Thresholds::live() : Thresholds::at($application->min_group ?? 1);

        return $thresholds->met(self::answered(new Collection([$application])));
    }
}
