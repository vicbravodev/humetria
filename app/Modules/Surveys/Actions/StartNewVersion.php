<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Actions;

use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Models\SurveyVersion;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * «Nueva versión»: copies the latest version, which already launched, as the next draft. The keys of its questions stay,
 * so a question copied keeps comparing across versions. The survey is locked while the number is taken: a double click
 * makes one version.
 */
final readonly class StartNewVersion
{
    /**
     * @throws ValidationException when the latest version is still a draft: that one is edited instead
     */
    public function handle(Survey $survey): SurveyVersion
    {
        return DB::transaction(function () use ($survey): SurveyVersion {
            $locked = Survey::query()->lockForUpdate()->findOrFail($survey->id);
            $latest = $locked->versions()->orderByDesc('number')->firstOrFail();
            if (! $latest->isFrozen()) {
                throw ValidationException::withMessages(['version' => "La versión {$latest->number} sigue en borrador: edítala en lugar de crear otra."]);
            }

            $version = $locked->versions()->create(['tenant_id' => $locked->tenant_id, 'number' => $latest->number + 1, 'definition' => $latest->definition]);
            Log::info('surveys.version_started', ['survey_id' => $locked->id, 'version_id' => $version->id, 'number' => $version->number]);

            return $version;
        });
    }
}
