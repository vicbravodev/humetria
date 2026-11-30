<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Actions;

use App\Modules\Surveys\Enums\SurveyMode;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Support\ValidatedDefinition;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Changes the mode of a survey that has not launched: each draft must fit the new mode, question by question. The survey
 * and its drafts are locked first (the order SaveDraft keeps), so a save at the same time never leaves a number, a date or
 * «Otra» in an anonymous survey.
 */
final readonly class ChangeMode
{
    /**
     * @throws ValidationException when the mode is locked or a question does not fit the new one
     */
    public function handle(Survey $survey, SurveyMode $mode): void
    {
        DB::transaction(function () use ($survey, $mode): void {
            $locked = Survey::query()->lockForUpdate()->findOrFail($survey->id);
            if ($locked->isModeLocked()) {
                throw ValidationException::withMessages(['mode' => 'El modo ya no cambia: la encuesta ya se lanzó. Para usar otro, duplícala.']);
            }

            foreach ($locked->versions()->whereNull('frozen_at')->lockForUpdate()->get() as $draft) {
                ValidatedDefinition::ofDraft($draft->definition, $mode);
            }

            $locked->update(['mode' => $mode]);
            Log::info('surveys.mode_changed', ['survey_id' => $locked->id, 'mode' => $mode->value]);
        });
    }
}
