<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Actions;

use App\Modules\Surveys\Enums\EntryChannel;
use App\Modules\Surveys\Enums\SurveyMode;
use App\Modules\Surveys\Enums\UnavailableReason;
use App\Modules\Surveys\Exceptions\ApplicationUnavailable;
use App\Modules\Surveys\Models\AnonymousComment;
use App\Modules\Surveys\Models\AnonymousResponse;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\IdentifiedResponse;
use App\Modules\Surveys\Models\Invitation;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Models\SurveyVersion;
use App\Modules\Surveys\Support\AnswerSheet;
use App\Modules\Surveys\Support\ApplicationAvailability;
use App\Modules\Surveys\Support\CheckedAnswers;
use App\Modules\Surveys\Support\Definition\SurveyDefinition;
use App\Modules\Surveys\Support\Respondent;
use App\Modules\Surveys\Support\SendingStop;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Takes one person's answers to an application of the current company, whole and once. The application is held first (a
 * close waits for the answer in progress, or the answer sees the close) and then the invitation, the order CloseApplication
 * keeps. Anonymous: the values in one row with the coarse group of the invitation (none by open link), each text in its own
 * row, nothing of the person and no time. Identified: one row with the person of the roster or the name written, the texts
 * among the answers (the text of «Otra» under `<key>.other`, beside its choice).
 */
final readonly class SubmitResponse
{
    public const int DEADLOCK_ATTEMPTS = 3; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    public function __construct(private SendingStop $sendingStop) {}

    /**
     * @param  array<array-key, mixed>  $answers  by question key
     *
     * @throws ApplicationUnavailable when it does not take this answer now
     * @throws ValidationException when an answer, or the name an identified survey asks for, does not hold
     */
    public function handle(Application $application, Respondent $respondent, array $answers): void
    {
        DB::transaction(function () use ($application, $respondent, $answers): void {
            $locked = Application::query()->lockForUpdate()->findOrFail($application->id);
            $this->ensureAvailable($locked, $respondent);
            $invitation = $respondent->invitation === null ? null : $this->lockInvitation($respondent->invitation, $locked);

            $survey = Survey::query()->findOrFail($locked->survey_id);
            if ($survey->mode === SurveyMode::Identified && $invitation === null && $respondent->name === null) {
                throw Respondent::nameMissing();
            }
            $version = SurveyVersion::query()->findOrFail($locked->version_id);
            $checked = AnswerSheet::check(SurveyDefinition::fromArray($version->definition, $survey->mode), $answers);

            $survey->mode === SurveyMode::Anonymous
                ? $this->storeAnonymous($locked, $invitation, $checked)
                : $this->storeIdentified($locked, $invitation, $respondent->name, $checked);
            $invitation?->update(['answered' => true]);

            Log::info('surveys.response_submitted', ['application_id' => $locked->id, 'mode' => $survey->mode->value]);
        }, self::DEADLOCK_ATTEMPTS);
    }

    /** @throws ApplicationUnavailable */
    private function ensureAvailable(Application $application, Respondent $respondent): void
    {
        $byRoster = $respondent->invitation !== null;
        $reason = match (true) {
            $this->sendingStop->reason() !== null => UnavailableReason::Suspended,
            $byRoster !== ($application->entry === EntryChannel::Roster) => UnavailableReason::Invalid,
            default => ApplicationAvailability::reason($application),
        };
        if ($reason !== null) {
            throw new ApplicationUnavailable($reason);
        }
    }

    /** @throws ApplicationUnavailable */
    private function lockInvitation(Invitation $invitation, Application $application): Invitation
    {
        $locked = Invitation::query()->lockForUpdate()->find($invitation->id);
        if ($locked === null || $locked->application_id !== $application->id) {
            throw new ApplicationUnavailable(UnavailableReason::Invalid);
        }
        $reason = match (true) {
            $locked->cancelled => UnavailableReason::Cancelled,
            $locked->answered => UnavailableReason::Answered,
            default => null,
        };
        if ($reason !== null) {
            throw new ApplicationUnavailable($reason);
        }

        return $locked;
    }

    private function storeAnonymous(Application $application, ?Invitation $invitation, CheckedAnswers $checked): void
    {
        AnonymousResponse::query()->create([
            'tenant_id' => $application->tenant_id,
            'application_id' => $application->id,
            'work_center_id' => $invitation?->work_center_id,
            'area_id' => $invitation?->area_id,
            'tenure_band' => $invitation?->tenure_band,
            'answers' => $checked->values,
        ]);
        foreach ($checked->texts as $key => $body) {
            AnonymousComment::query()->create(['tenant_id' => $application->tenant_id, 'application_id' => $application->id, 'question_key' => $key, 'body' => $body]);
        }
    }

    private function storeIdentified(Application $application, ?Invitation $invitation, ?string $name, CheckedAnswers $checked): void
    {
        $answers = $checked->values;
        foreach ($checked->texts as $key => $text) {
            $answers[array_key_exists($key, $checked->values) ? "{$key}.other" : $key] = $text;
        }

        IdentifiedResponse::query()->create([
            'tenant_id' => $application->tenant_id,
            'application_id' => $application->id,
            'employee_id' => $invitation?->employee_id,
            'respondent_name' => $invitation === null ? $name : null,
            'answers' => $answers,
            'submitted_at' => now(),
        ]);
    }
}
