<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Support;

use App\Modules\Surveys\Enums\SurveyMode;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Models\SurveyVersion;
use App\Modules\Tenancy\Contracts\Companies;
use Carbon\CarbonImmutable;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The page a person answers an application on (`surveys/respond`), by any of its links: the survey while it takes answers,
 * the thanks, or why it takes none. The questions travel only while it takes answers; nothing of the person ever does.
 */
final readonly class RespondPage
{
    public const string ANONYMOUS_NOTICE = 'Sus respuestas son anónimas: no se guarda su nombre ni la hora en que contesta.';

    public const string IDENTIFIED_NOTICE = 'Esta encuesta registra su nombre junto con sus respuestas y RH puede verlas.';

    public function __construct(private Companies $companies) {}

    /**
     * `$askName` only where the person writes who they are (an identified survey by open link). `$personal` only on the
     * personal link of one invitation: one person on their own phone, so its closed answers may wait there and a send
     * that found no network goes again by itself (it serves once). An open link or a tablet keeps nothing and resends nothing.
     */
    public function render(Application $application, string $state, string $submitUrl, bool $askName, bool $personal = false): Response
    {
        return Inertia::render('surveys/respond', [...$this->props($application, $state, $submitUrl, $askName), 'personal' => $personal]);
    }

    /**
     * The same page on a tablet in modo tableta (`surveys/kiosk`): one person after another at one address, so the thanks
     * clears itself into a blank survey after `kiosk_reset_seconds`.
     */
    public function kiosk(Application $application, string $state, string $submitUrl, bool $askName): Response
    {
        return Inertia::render('surveys/kiosk', [
            ...$this->props($application, $state, $submitUrl, $askName),
            'personal' => false,
            'resetSeconds' => config()->integer('surveys.kiosk_reset_seconds'),
        ]);
    }

    /** @return array<string, mixed> */
    private function props(Application $application, string $state, string $submitUrl, bool $askName): array
    {
        $survey = Survey::query()->findOrFail($application->survey_id);
        $definition = SurveyVersion::query()->findOrFail($application->version_id)->definition;
        $anonymous = $survey->mode === SurveyMode::Anonymous;

        return [
            'state' => $state,
            'mode' => $survey->mode->value,
            'companyName' => $this->companies->current()->tradeName,
            'title' => $survey->name,
            'definition' => $state === 'answering' ? $definition : null,
            // What the application is about travels only to whoever answers or just answered; a link that takes none shows less.
            'fields' => in_array($state, ['answering', 'thanks'], true) ? $this->fields($definition, $application->field_values) : null,
            'askName' => $askName,
            'notice' => $anonymous ? self::ANONYMOUS_NOTICE : self::IDENTIFIED_NOTICE,
            'minGroupWarning' => $anonymous && $application->min_group === 1,
            'submitUrl' => $submitUrl,
            'opensOn' => self::day($application->opens_on),
            'closesOn' => self::day($application->closes_on),
        ];
    }

    /**
     * The fields of the application with their values, by the labels of its version, in the version's order.
     *
     * @param  array<array-key, mixed>  $definition
     * @param  array<array-key, mixed>  $values
     * @return list<array{label: string, value: string}>
     */
    private function fields(array $definition, array $values): array
    {
        $fields = [];
        foreach (is_array($definition['fields'] ?? null) ? $definition['fields'] : [] as $field) {
            $value = is_array($field) && is_string($field['key'] ?? null) ? $values[$field['key']] ?? null : null;
            if (is_string($value) && is_string($field['label'] ?? null)) {
                $fields[] = ['label' => $field['label'], 'value' => $value];
            }
        }

        return $fields;
    }

    /** «jueves 3 de diciembre», as the person reads a day. */
    private static function day(CarbonImmutable $day): string
    {
        return $day->isoFormat('dddd D [de] MMMM');
    }
}
