<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Actions;

use App\Actions\RecordAudit;
use App\Modules\Surveys\Enums\ApplicationStatus;
use App\Modules\Surveys\Enums\EntryChannel;
use App\Modules\Surveys\Enums\QuestionType;
use App\Modules\Surveys\Exceptions\ApplicationCannotLaunch;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Models\SurveyVersion;
use App\Modules\Surveys\Support\ApplicationFieldValues;
use App\Modules\Surveys\Support\Definition\DefinitionError;
use App\Modules\Surveys\Support\Definition\Question;
use App\Modules\Surveys\Support\Definition\SurveyDefinition;
use App\Modules\Surveys\Support\SurveyClock;
use App\Modules\Tenancy\Contracts\GroupMinimums;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Launches a draft application: its version freezes, the mode of its survey stops changing and the company's minimum per
 * group of today is the one it keeps. It opens today when its first day is today in Mexico; a later one waits, scheduled.
 * An open link gets its token: only its hash finds it, and an encrypted copy draws the QR again. The survey, the version and
 * the application are locked in that order (the one SaveDraft and ChangeMode keep), so a save at the same time never lands
 * on a frozen version.
 */
final readonly class LaunchApplication
{
    public const int TOKEN_LENGTH = 40;

    public function __construct(private GroupMinimums $groupMinimums, private RecordAudit $recordAudit) {}

    /**
     * @throws ApplicationCannotLaunch when it already launched, its days are over or its version has no question
     * @throws ValidationException when a field of it is not in the version any more
     */
    public function handle(Application $application): Application
    {
        return DB::transaction(function () use ($application): Application {
            $survey = Survey::query()->lockForUpdate()->findOrFail($application->survey_id);
            $version = SurveyVersion::query()->lockForUpdate()->findOrFail($application->version_id);
            $locked = Application::query()->lockForUpdate()->findOrFail($application->id);

            $this->ensureLaunchable($locked, $survey, $version);

            $token = Str::random(self::TOKEN_LENGTH);
            $minGroup = $this->groupMinimums->current();
            $status = $locked->opens_on->greaterThan(SurveyClock::today()) ? ApplicationStatus::Scheduled : ApplicationStatus::Open;

            if (! $version->isFrozen()) {
                $version->update(['frozen_at' => now()]);
            }
            if (! $survey->isModeLocked()) {
                $survey->update(['mode_locked_at' => now()]);
            }
            $locked->update([
                'status' => $status,
                'min_group' => $minGroup,
                'public_token_hash' => hash('sha256', $token),
                'public_token_encrypted' => Crypt::encryptString($token),
            ]);

            Log::info('surveys.application_launched', ['survey_id' => $survey->id, 'application_id' => $locked->id, 'status' => $status->value, 'min_group' => $minGroup]);
            $this->recordAudit->handle('surveys.application_launched', $locked, ['survey_id' => $survey->id, 'entry' => $locked->entry->value, 'status' => $status->value, 'min_group' => $minGroup]);

            return $locked;
        });
    }

    /**
     * @throws ApplicationCannotLaunch
     * @throws ValidationException
     */
    private function ensureLaunchable(Application $application, Survey $survey, SurveyVersion $version): void
    {
        $today = SurveyClock::today();
        $problem = match (true) {
            $application->status !== ApplicationStatus::Draft => ['status', ApplicationCannotLaunch::NOT_DRAFT],
            // By roster it launches once it sends its invitations; until then, only by open link.
            $application->entry === EntryChannel::Roster => ['entry', ApplicationCannotLaunch::ROSTER_SOON],
            $application->closes_on->lessThan($today) => ['closes_on', ApplicationCannotLaunch::CLOSES_ON_PAST],
            $application->opens_on->lessThan($today) => ['opens_on', ApplicationCannotLaunch::OPENS_ON_PAST],
            default => null,
        };
        if ($problem !== null) {
            throw ApplicationCannotLaunch::because(...$problem);
        }

        try {
            $definition = SurveyDefinition::fromArray($version->definition, $survey->mode);
        } catch (DefinitionError) {
            throw ApplicationCannotLaunch::because('definition', ApplicationCannotLaunch::NO_QUESTIONS);
        }
        $asked = array_filter($definition->questions(), fn (Question $question): bool => $question->type !== QuestionType::Info);
        if ($asked === []) {
            throw ApplicationCannotLaunch::because('definition', ApplicationCannotLaunch::NO_QUESTIONS);
        }

        // The draft version may have lost a field since the application was made.
        ApplicationFieldValues::check($application->field_values, ApplicationFieldValues::keysOf($version->definition));
    }
}
