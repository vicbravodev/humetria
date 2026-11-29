<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Actions;

use App\Modules\Organization\Contracts\Areas;
use App\Modules\Surveys\Enums\ApplicationStatus;
use App\Modules\Surveys\Enums\EntryChannel;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\SurveyVersion;
use App\Modules\Surveys\Support\ApplicationFieldValues;
use App\Modules\Surveys\Support\SurveyClock;
use App\Modules\Tenancy\Contracts\WorkCenters;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Prepares a time a version is applied, as a draft: nothing goes out until it launches. Its fields take only the keys of the
 * version, each from 1 to 120 characters, the required ones always. By roster it needs its audience (work centers and areas of the company; none of
 * either is the whole company); an open link reaches whoever has it, so it keeps none.
 */
final readonly class CreateApplication
{
    public function __construct(private WorkCenters $workCenters, private Areas $areas) {}

    /**
     * @param  array<array-key, mixed>  $fieldValues  by field key
     * @param  array{work_center_ids?: list<string>, area_ids?: list<string>}  $audience  empty when none was sent
     *
     * @throws ValidationException when a day, a field or the audience does not hold
     */
    public function handle(
        SurveyVersion $version,
        string $name,
        EntryChannel $entry,
        CarbonImmutable $opensOn,
        CarbonImmutable $closesOn,
        array $fieldValues,
        array $audience,
        ?int $expectedCount = null,
    ): Application {
        $application = Application::query()->create([
            'tenant_id' => $version->tenant_id,
            'survey_id' => $version->survey_id,
            'version_id' => $version->id,
            'status' => ApplicationStatus::Draft,
            ...$this->checked($version, $name, $entry, $opensOn, $closesOn, $fieldValues, $audience, $expectedCount),
        ]);

        Log::info('surveys.application_created', ['survey_id' => $version->survey_id, 'application_id' => $application->id, 'entry' => $entry->value]);

        return $application;
    }

    /**
     * What a draft of `$version` keeps, once checked: also what a change of a draft keeps (UpdateDraftApplication).
     *
     * @param  array<array-key, mixed>  $fieldValues  by field key
     * @param  array{work_center_ids?: list<string>, area_ids?: list<string>}  $audience  empty when none was sent
     * @return array{name: string, entry: EntryChannel, opens_on: string, closes_on: string, field_values: array<string, string>, audience: array{work_center_ids: list<string>, area_ids: list<string>}|array{}, expected_count: int|null}
     *
     * @throws ValidationException when a day, a field or the audience does not hold
     */
    public function checked(
        SurveyVersion $version,
        string $name,
        EntryChannel $entry,
        CarbonImmutable $opensOn,
        CarbonImmutable $closesOn,
        array $fieldValues,
        array $audience,
        ?int $expectedCount,
    ): array {
        if ($opensOn->lessThan(SurveyClock::today())) {
            throw ValidationException::withMessages(['opens_on' => 'La fecha de apertura no puede ser anterior a hoy.']);
        }

        return [
            'name' => $name,
            'entry' => $entry,
            'opens_on' => $opensOn->toDateString(),
            'closes_on' => $closesOn->toDateString(),
            'field_values' => ApplicationFieldValues::check($fieldValues, ApplicationFieldValues::keysOf($version->definition), ApplicationFieldValues::requiredKeysOf($version->definition)),
            'audience' => $entry === EntryChannel::Roster ? $this->audience($audience) : [],
            'expected_count' => $expectedCount,
        ];
    }

    /**
     * @param  array{work_center_ids?: list<string>, area_ids?: list<string>}  $audience
     * @return array{work_center_ids: list<string>, area_ids: list<string>}
     */
    private function audience(array $audience): array
    {
        if ($audience === []) {
            throw ValidationException::withMessages(['audience' => 'Elige a quién va: toda la empresa o algunos centros y áreas.']);
        }

        $centers = array_values(array_unique($audience['work_center_ids'] ?? []));
        $areas = array_values(array_unique($audience['area_ids'] ?? []));
        $errors = [];
        foreach ($centers as $center) {
            if ($this->workCenters->findActive($center) === null) {
                $errors['audience.work_center_ids'] = 'Elige centros de trabajo de la empresa.';
            }
        }
        if (count($this->areas->names($areas)) !== count($areas)) {
            $errors['audience.area_ids'] = 'Elige áreas de la empresa.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return ['work_center_ids' => $centers, 'area_ids' => $areas];
    }
}
