<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Actions;

use App\Modules\Surveys\Exceptions\VersionFrozen;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Models\SurveyVersion;
use App\Modules\Surveys\Support\ValidatedDefinition;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Saves what a draft version asks, checked against the mode of its survey. The survey and the version are locked first (the
 * order ChangeMode keeps), so a launch or a change of mode never meets a half-saved draft.
 */
final readonly class SaveDraft
{
    /**
     * @param  array<array-key, mixed>  $definition
     *
     * @throws VersionFrozen when the version already launched
     * @throws ValidationException with each error of the definition by its path
     */
    public function handle(SurveyVersion $version, array $definition): SurveyVersion
    {
        return DB::transaction(function () use ($version, $definition): SurveyVersion {
            $survey = Survey::query()->lockForUpdate()->findOrFail($version->survey_id);
            $locked = SurveyVersion::query()->lockForUpdate()->findOrFail($version->id);
            if ($locked->isFrozen()) {
                throw VersionFrozen::make();
            }

            $locked->update(['definition' => ValidatedDefinition::of($definition, $survey->mode)]);
            Log::info('surveys.draft_saved', ['survey_id' => $survey->id, 'version_id' => $locked->id, 'number' => $locked->number]);

            return $locked;
        });
    }
}
