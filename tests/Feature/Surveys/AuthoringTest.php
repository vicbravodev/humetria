<?php

declare(strict_types=1);

use App\Modules\Surveys\Actions\CreateSurvey;
use App\Modules\Surveys\Enums\SurveyMode;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Support\Templates\HumetriaTemplates;
use App\Modules\Surveys\Support\ValidatedDefinition;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

mutates(CreateSurvey::class, ValidatedDefinition::class);

beforeEach(function (): void {
    $this->tenant = surveysCompany();
    $this->hr = memberOf($this->tenant, TenantRole::Hr);
});

describe('creating', function (): void {
    it('creates a survey of whoever makes it, with an empty version 1 to build', function (): void {
        Log::spy();

        $this->actingAs($this->hr)->postJson(route('tenant.surveys.store', $this->tenant), ['name' => '  Clima de planta ', 'mode' => 'identified'])->assertRedirect();

        workIn($this->tenant);
        $survey = Survey::query()->with('versions')->sole();
        expect($survey->name)->toBe('Clima de planta')
            ->and($survey->mode)->toBe(SurveyMode::Identified)
            ->and($survey->owner_user_id)->toBe($this->hr->id)
            ->and($survey->isModeLocked())->toBeFalse()
            ->and($survey->versions)->toHaveCount(1)
            ->and($survey->versions[0]->number)->toBe(1)
            ->and($survey->versions[0]->isFrozen())->toBeFalse()
            ->and($survey->versions[0]->definition)->toEqual(['sections' => [], 'fields' => []]);
        Log::shouldHaveReceived('info')->with('surveys.created', ['survey_id' => $survey->id, 'mode' => 'identified', 'template' => null])->once();
    });

    it('starts from a template of Humetria, with its definition as the draft', function (): void {
        $this->actingAs($this->hr)->postJson(route('tenant.surveys.store', $this->tenant), ['name' => 'Capacitación', 'mode' => 'anonymous', 'template' => 'training'])->assertRedirect();

        workIn($this->tenant);
        expect(Survey::query()->sole()->versions()->sole()->definition)->toEqual(HumetriaTemplates::all()['training']['definition']);
    });

    it('refuses a template whose questions do not fit the mode, question by question', function (): void {
        $this->actingAs($this->hr)->postJson(route('tenant.surveys.store', $this->tenant), ['name' => 'Salida', 'mode' => 'anonymous', 'template' => 'exit'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['definition.sections.0.questions.0.allowOther' => '«Otra» solo está disponible en encuestas identificadas.']);

        workIn($this->tenant);
        expect(Survey::query()->count())->toBe(0);
    });

    it('refuses what does not name a survey', function (array $input, string $field): void {
        $this->actingAs($this->hr)->postJson(route('tenant.surveys.store', $this->tenant), [...['name' => 'Comedor', 'mode' => 'anonymous'], ...$input])
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);
    })->with([
        'no name' => [['name' => '  '], 'name'],
        'a name of 121 characters' => [['name' => str_repeat('a', 121)], 'name'],
        'an unknown mode' => [['mode' => 'confidential'], 'mode'],
        'an unknown template' => [['template' => 'payroll'], 'template'],
    ]);

    it('takes a name of exactly 120 characters', function (): void {
        $this->actingAs($this->hr)->postJson(route('tenant.surveys.store', $this->tenant), ['name' => str_repeat('a', 120), 'mode' => 'anonymous'])->assertRedirect();
    });

    it('does not let a viewer create one', function (): void {
        $this->actingAs(memberOf($this->tenant, TenantRole::Viewer))->postJson(route('tenant.surveys.store', $this->tenant), [])->assertForbidden();
    });

    it('never makes a survey for someone who is not of the company', function (): void {
        $stranger = memberOf(Tenant::factory()->create(), TenantRole::Hr);
        workIn($this->tenant);

        expect(fn () => resolve(CreateSurvey::class)->handle('Comedor', SurveyMode::Anonymous, $stranger->id, null))->toThrow(ValidationException::class)
            ->and(Survey::query()->count())->toBe(0);
    });
});
