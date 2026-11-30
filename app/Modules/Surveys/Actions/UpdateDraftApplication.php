<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Actions;

use App\Modules\Surveys\Enums\ApplicationStatus;
use App\Modules\Surveys\Enums\EntryChannel;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\SurveyVersion;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Changes a draft application, checked as a new one is (CreateApplication), on its own version. One that launched never
 * changes here: what it promised to the people it reached stays as it was.
 */
final readonly class UpdateDraftApplication
{
    public const string NOT_DRAFT = 'Solo se cambia una aplicación en borrador.';

    public function __construct(private CreateApplication $create) {}

    /**
     * @param  array<array-key, mixed>  $fieldValues  by field key
     * @param  array{work_center_ids?: list<string>, area_ids?: list<string>}  $audience  empty when none was sent
     *
     * @throws ValidationException when it launched, or a day, a field or the audience does not hold
     */
    public function handle(
        Application $draft,
        string $name,
        EntryChannel $entry,
        CarbonImmutable $opensOn,
        CarbonImmutable $closesOn,
        array $fieldValues,
        array $audience,
        ?int $expectedCount,
    ): Application {
        return DB::transaction(function () use ($draft, $name, $entry, $opensOn, $closesOn, $fieldValues, $audience, $expectedCount): Application {
            $version = SurveyVersion::query()->lockForUpdate()->findOrFail($draft->version_id);
            $locked = Application::query()->lockForUpdate()->findOrFail($draft->id);
            if ($locked->status !== ApplicationStatus::Draft) {
                throw ValidationException::withMessages(['status' => self::NOT_DRAFT]);
            }

            $locked->update($this->create->checked($version, $name, $entry, $opensOn, $closesOn, $fieldValues, $audience, $expectedCount));
            Log::info('surveys.application_updated', ['survey_id' => $locked->survey_id, 'application_id' => $locked->id, 'entry' => $entry->value]);

            return $locked;
        });
    }
}
