<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Actions;

use App\Modules\Surveys\Enums\SurveyMode;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Support\Templates\HumetriaTemplates;
use App\Modules\Surveys\Support\ValidatedDefinition;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use App\Modules\Tenancy\Contracts\Members;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * Makes a survey of the current company for one of its members, with version 1 as a draft: empty, or the definition of a
 * template of Humetria, which must fit the mode chosen.
 */
final readonly class CreateSurvey
{
    public const array BLANK = ['sections' => [], 'fields' => []]; // @pest-mutate-ignore: RemoveArrayItem

    public function __construct(private CurrentTenant $tenant, private Members $members) {}

    /**
     * @throws ValidationException when the template does not exist or does not fit the mode, or the person is not of the company
     */
    public function handle(string $name, SurveyMode $mode, int $ownerUserId, ?string $templateKey): Survey
    {
        $definition = $templateKey === null
            ? self::BLANK
            : (HumetriaTemplates::all()[$templateKey]['definition'] ?? throw ValidationException::withMessages(['template' => 'Esa plantilla no existe.']));

        $survey = $this->withDefinition($name, $mode, $ownerUserId, $definition);
        Log::info('surveys.created', ['survey_id' => $survey->id, 'mode' => $mode->value, 'template' => $templateKey]);

        return $survey;
    }

    /**
     * The survey with that definition as its version 1, checked against the mode unless it has no section yet.
     *
     * @param  array<array-key, mixed>  $definition
     *
     * @throws ValidationException
     */
    public function withDefinition(string $name, SurveyMode $mode, int $ownerUserId, array $definition): Survey
    {
        if ($this->members->find($ownerUserId) === null) {
            throw ValidationException::withMessages(['owner' => 'Solo alguien de la empresa puede crear encuestas.']);
        }
        $definition = ValidatedDefinition::ofDraft($definition, $mode);
        $tenantId = $this->tenant->id();

        return DB::transaction(function () use ($name, $mode, $ownerUserId, $definition, $tenantId): Survey {
            $survey = Survey::query()->create(['tenant_id' => $tenantId, 'name' => $name, 'mode' => $mode, 'owner_user_id' => $ownerUserId]);
            $survey->versions()->create(['tenant_id' => $tenantId, 'number' => 1, 'definition' => $definition]);

            return $survey;
        });
    }
}
