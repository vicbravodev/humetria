<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Surveys\Actions\ChangeMode;
use App\Modules\Surveys\Actions\CreateSurvey;
use App\Modules\Surveys\Actions\DuplicateSurvey;
use App\Modules\Surveys\Actions\SaveDraft;
use App\Modules\Surveys\Actions\StartNewVersion;
use App\Modules\Surveys\Enums\SurveyMode;
use App\Modules\Surveys\Http\Requests\ChangeModeRequest;
use App\Modules\Surveys\Http\Requests\DuplicateSurveyRequest;
use App\Modules\Surveys\Http\Requests\SaveDraftRequest;
use App\Modules\Surveys\Http\Requests\StoreSurveyRequest;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Models\SurveyVersion;
use App\Modules\Surveys\Support\Definition\SurveyDefinition;
use App\Modules\Surveys\Support\Templates\HumetriaTemplates;
use App\Modules\Surveys\Support\ValidatedDefinition;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

mutates(CreateSurvey::class, ValidatedDefinition::class, SaveDraft::class, StartNewVersion::class, DuplicateSurvey::class, ChangeMode::class, StoreSurveyRequest::class, SaveDraftRequest::class, DuplicateSurveyRequest::class, ChangeModeRequest::class);

/** A survey of `$tenant` made by `$creator` in `$mode`, with an empty draft as its version 1. */
function authoredSurvey(Tenant $tenant, User $creator, SurveyMode $mode = SurveyMode::Anonymous): Survey
{
    $survey = Survey::factory()->create(['tenant_id' => $tenant->id, 'owner_user_id' => $creator->id, 'mode' => $mode]);
    SurveyVersion::factory()->create(['tenant_id' => $tenant->id, 'survey_id' => $survey->id]);

    return $survey;
}

/**
 * A valid anonymous definition of `$sections` sections with `$questions` yes/no questions each, the titles `$title` long.
 *
 * @return array<string, mixed>
 */
function sizedDefinition(int $sections, int $questions, int $title = 10): array
{
    return [
        'sections' => array_map(fn (int $s): array => [
            'key' => sprintf('s_%08d', $s), 'title' => str_repeat('s', $title), 'visibleWhen' => null,
            'questions' => array_map(fn (int $q): array => ['key' => sprintf('q_%04d%04d', $s, $q), 'type' => 'yes_no', 'title' => str_repeat('q', $title), 'required' => false], range(1, $questions)),
        ], range(1, $sections)),
        'fields' => [],
    ];
}

/** @return list<string> every key a definition gives its sections, questions and fields, in order */
function definitionKeys(array $definition): array
{
    $keys = [];
    foreach ($definition['sections'] as $section) {
        $keys = [...$keys, $section['key'], ...array_column($section['questions'], 'key')];
    }

    return [...$keys, ...array_column($definition['fields'], 'key')];
}

/** A survey of `$tenant` by `$creator` whose only version holds the valid fixture `$fixture`, frozen or not. */
function surveyWith(Tenant $tenant, User $creator, string $fixture, SurveyMode $mode, bool $frozen = false): Survey
{
    $survey = authoredSurvey($tenant, $creator, $mode);
    workIn($tenant);
    $survey->versions()->sole()->update(['definition' => SurveyDefinition::fromArray(validSurveyDefinition($fixture), $mode)->toArray(), 'frozen_at' => $frozen ? now() : null]);

    return $survey;
}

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

    it('does not let create one whoever manages surveys but cannot view them', function (): void {
        $this->actingAs(memberHolding($this->tenant, ['manage-surveys']))->postJson(route('tenant.surveys.store', $this->tenant), ['name' => 'Comedor', 'mode' => 'anonymous'])->assertForbidden();

        workIn($this->tenant);
        expect(Survey::query()->count())->toBe(0);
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

describe('saving the draft', function (): void {
    beforeEach(function (): void {
        $this->survey = authoredSurvey($this->tenant, $this->hr);
        workIn($this->tenant);
        $this->version = $this->survey->versions()->sole();
        $this->save = fn (array $body, ?SurveyVersion $version = null) => $this->actingAs($this->hr)
            ->putJson(route('tenant.surveys.builder.save', [$this->tenant, $this->survey, $version ?? $this->version]), $body);
    });

    it('keeps the definition as SurveyDefinition reads it, never what came in', function (): void {
        Log::spy();
        $sent = validSurveyDefinition();
        $sent['sections'][0]['questions'][1]['title'] = '  ¿Tomó el curso completo?  ';
        $sent['sections'][0]['questions'][1]['unknown'] = 'ignored';

        ($this->save)(['definition' => $sent])->assertRedirect();

        $kept = $this->version->refresh()->definition;
        expect($kept)->toEqual(SurveyDefinition::fromArray(validSurveyDefinition(), SurveyMode::Anonymous)->toArray())
            ->and($kept['sections'][0]['questions'][1])->not->toHaveKey('unknown');
        Log::shouldHaveReceived('info')->with('surveys.draft_saved', ['survey_id' => $this->survey->id, 'version_id' => $this->version->id, 'number' => 1])->once();
    });

    it('sends back each error of the definition by its path, and keeps what there was', function (): void {
        ($this->save)(['definition' => validSurveyDefinition('identified-every-extra')])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['definition.sections.0.questions.0.type' => 'Este tipo de pregunta solo está disponible en encuestas identificadas.']);

        expect($this->version->refresh()->definition)->toEqual(CreateSurvey::BLANK);
    });

    it('does not change a version that already launched', function (): void {
        $this->version->update(['frozen_at' => now()]);
        $before = $this->version->refresh()->updated_at;

        ($this->save)(['definition' => validSurveyDefinition()])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['definition' => 'Esta versión ya se lanzó. Crea una versión nueva.']);

        expect($this->version->refresh()->definition)->toEqual(CreateSurvey::BLANK)
            ->and($this->version->updated_at)->toEqual($before);
    });

    it('takes only JSON, so each answer keeps its type', function (): void {
        $this->actingAs($this->hr)
            ->put(route('tenant.surveys.builder.save', [$this->tenant, $this->survey, $this->version]), ['definition' => validSurveyDefinition()], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['definition' => 'Guarda la encuesta desde el constructor.']);
    });

    it('takes a survey up to its size', function (array $definition): void {
        ($this->save)(['definition' => $definition])->assertRedirect();
    })->with([
        '30 sections' => [fn (): array => sizedDefinition(30, 2)],
        '60 questions' => [fn (): array => sizedDefinition(3, 20)],
        'titles of 300 characters' => [fn (): array => sizedDefinition(1, 1, 300)],
        'options of 120 characters' => [function (): array {
            $definition = validSurveyDefinition();
            $definition['sections'][0]['questions'][2]['options'][0] = str_repeat('o', 120);

            return $definition;
        }],
    ]);

    it('refuses a survey past its size before reading it', function (array $definition, string $message): void {
        ($this->save)(['definition' => $definition])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['definition' => $message]);
    })->with([
        '31 sections' => [fn (): array => sizedDefinition(31, 1), 'Una encuesta lleva hasta 30 secciones.'],
        '61 questions' => [function (): array {
            $definition = sizedDefinition(3, 20);
            $definition['sections'][2]['questions'][] = ['key' => 'q_extra001', 'type' => 'yes_no', 'title' => 'Otra más', 'required' => false];

            return $definition;
        }, 'Una encuesta lleva hasta 60 preguntas.'],
        'a section title of 301 characters' => [function (): array {
            $definition = sizedDefinition(1, 1);
            $definition['sections'][0]['title'] = str_repeat('s', 301);

            return $definition;
        }, 'Cada título o etiqueta lleva hasta 300 caracteres.'],
        'a question title of 301 characters' => [fn (): array => sizedDefinition(1, 1, 301), 'Cada título o etiqueta lleva hasta 300 caracteres.'],
        'a scale label of 301 characters' => [function (): array {
            $definition = validSurveyDefinition();
            $definition['sections'][1]['questions'][0]['scaleLabels'][1] = str_repeat('l', 301);

            return $definition;
        }, 'Cada título o etiqueta lleva hasta 300 caracteres.'],
        'a field label of 301 characters' => [function (): array {
            $definition = validSurveyDefinition();
            $definition['fields'][0]['label'] = str_repeat('f', 301);

            return $definition;
        }, 'Cada título o etiqueta lleva hasta 300 caracteres.'],
        'an option of 121 characters' => [function (): array {
            $definition = validSurveyDefinition();
            $definition['sections'][0]['questions'][2]['options'][0] = str_repeat('o', 121);

            return $definition;
        }, 'Cada opción o afirmación lleva hasta 120 caracteres.'],
        'a matrix row of 121 characters' => [function (): array {
            $definition = validSurveyDefinition();
            $definition['sections'][1]['questions'][1]['rows'][0] = str_repeat('r', 121);

            return $definition;
        }, 'Cada opción o afirmación lleva hasta 120 caracteres.'],
    ]);

    it('refuses a definition that is not one', function (mixed $definition): void {
        ($this->save)(['definition' => $definition])->assertUnprocessable()->assertJsonValidationErrors('definition');
    })->with(['missing' => [null], 'a text' => ['secciones']]);

    it('answers 404 to a version of another survey', function (): void {
        $other = authoredSurvey($this->tenant, $this->hr);

        ($this->save)(['definition' => validSurveyDefinition()], $other->versions()->sole())->assertNotFound();
    });
});

describe('a new version', function (): void {
    it('copies the version that launched as a draft, with the keys of its questions', function (): void {
        Log::spy();
        $survey = surveyWith($this->tenant, $this->hr, 'anonymous-training', SurveyMode::Anonymous, frozen: true);

        $this->actingAs($this->hr)->postJson(route('tenant.surveys.versions.store', [$this->tenant, $survey]))->assertRedirect();

        [$first, $second] = $survey->versions()->orderBy('number')->get()->all();
        expect($second->number)->toBe(2)
            ->and($second->isFrozen())->toBeFalse()
            ->and($second->definition)->toEqual($first->definition)
            ->and(definitionKeys($second->definition))->toBe(definitionKeys($first->definition));
        Log::shouldHaveReceived('info')->with('surveys.version_started', ['survey_id' => $survey->id, 'version_id' => $second->id, 'number' => 2])->once();
    });

    it('is not made while the latest one is still a draft', function (): void {
        $survey = surveyWith($this->tenant, $this->hr, 'anonymous-training', SurveyMode::Anonymous);

        $this->actingAs($this->hr)->postJson(route('tenant.surveys.versions.store', [$this->tenant, $survey]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['version' => 'La versión 1 sigue en borrador: edítala en lugar de crear otra.']);

        expect($survey->versions()->count())->toBe(1);
    });
});

describe('duplicating', function (): void {
    it('makes a survey of whoever duplicates it, with new keys and its rules on them', function (): void {
        Log::spy();
        $source = surveyWith($this->tenant, memberOf($this->tenant, TenantRole::Hr), 'chained-rules', SurveyMode::Anonymous, frozen: true);
        $owner = ownerOf($this->tenant);
        $before = $source->versions()->sole()->definition;

        $this->actingAs($owner)->postJson(route('tenant.surveys.duplicate', [$this->tenant, $source]), ['name' => 'Copia', 'mode' => 'identified'])->assertRedirect();

        $copy = Survey::query()->where('name', 'Copia')->sole();
        $version = $copy->versions()->sole();
        $old = definitionKeys($before);
        $new = definitionKeys($version->definition);
        $renamed = array_combine($old, $new);
        expect($copy->owner_user_id)->toBe($owner->id)
            ->and($copy->mode)->toBe(SurveyMode::Identified)
            ->and($version->isFrozen())->toBeFalse()
            ->and(array_intersect($old, $new))->toBe([])
            ->and($new)->toHaveCount(count(array_unique($new)))
            ->and(SurveyDefinition::fromArray($version->definition, SurveyMode::Identified)->toArray())->toEqual($version->definition)
            ->and(array_map(fn (array $section): ?string => $section['visibleWhen']['questionKey'] ?? null, $version->definition['sections']))
            ->toBe(array_map(fn (array $section): ?string => isset($section['visibleWhen']) ? $renamed[$section['visibleWhen']['questionKey']] : null, $before['sections']))
            ->and($source->versions()->sole()->definition)->toEqual($before);
        Log::shouldHaveReceived('info')->with('surveys.duplicated', ['survey_id' => $copy->id, 'source_id' => $source->id, 'mode' => 'identified'])->once();
    });

    it('keeps its main question, on its new key, and its goal', function (): void {
        $source = surveyWith($this->tenant, $this->hr, 'main-scale-goal-floor', SurveyMode::Anonymous, frozen: true);
        $source->versions()->sole()->update(['definition' => [...$source->versions()->sole()->definition, 'goal' => 80]]);

        $this->actingAs($this->hr)->postJson(route('tenant.surveys.duplicate', [$this->tenant, $source]), ['name' => 'Copia', 'mode' => 'anonymous'])->assertRedirect();

        workIn($this->tenant);
        $copy = Survey::query()->where('name', 'Copia')->sole()->versions()->sole()->definition;
        $clarity = collect($copy['sections'][0]['questions'])->firstWhere('title', 'El instructor explicó con claridad');
        expect($copy['mainQuestionKey'])->toBe($clarity['key'])
            ->and($copy['mainQuestionKey'])->not->toBe('q_clarity1')
            ->and($copy['goal'])->toBe(80);
    });

    it('duplicates a survey with nothing built yet', function (): void {
        $source = authoredSurvey($this->tenant, $this->hr);

        $this->actingAs($this->hr)->postJson(route('tenant.surveys.duplicate', [$this->tenant, $source]), ['name' => 'Copia', 'mode' => 'anonymous'])->assertRedirect();

        workIn($this->tenant);
        expect(Survey::query()->where('name', 'Copia')->sole()->versions()->sole()->definition)->toEqual(CreateSurvey::BLANK);
    });

    it('refuses to make anonymous a survey with questions only an identified one asks, question by question', function (): void {
        $source = surveyWith($this->tenant, $this->hr, 'identified-every-extra', SurveyMode::Identified);

        $this->actingAs($this->hr)->postJson(route('tenant.surveys.duplicate', [$this->tenant, $source]), ['name' => 'Copia', 'mode' => 'anonymous'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['definition.sections.0.questions.0.type' => 'Este tipo de pregunta solo está disponible en encuestas identificadas.']);

        expect(Survey::query()->count())->toBe(1);
    });

    it('refuses what does not name the copy', function (array $input, string $field): void {
        $source = authoredSurvey($this->tenant, $this->hr);

        $this->actingAs($this->hr)->postJson(route('tenant.surveys.duplicate', [$this->tenant, $source]), [...['name' => 'Copia', 'mode' => 'anonymous'], ...$input])
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);
    })->with([
        'no name' => [['name' => ''], 'name'],
        'a name of 121 characters' => [['name' => str_repeat('a', 121)], 'name'],
        'an unknown mode' => [['mode' => 'confidential'], 'mode'],
    ]);
});

describe('changing the mode', function (): void {
    it('changes the mode of a survey that has not launched', function (): void {
        Log::spy();
        $survey = surveyWith($this->tenant, $this->hr, 'anonymous-training', SurveyMode::Anonymous);

        $this->actingAs($this->hr)->putJson(route('tenant.surveys.mode', [$this->tenant, $survey]), ['mode' => 'identified'])->assertRedirect();

        expect($survey->refresh()->mode)->toBe(SurveyMode::Identified);
        Log::shouldHaveReceived('info')->with('surveys.mode_changed', ['survey_id' => $survey->id, 'mode' => 'identified'])->once();
    });

    it('changes the mode of a survey with nothing built yet', function (): void {
        $survey = authoredSurvey($this->tenant, $this->hr, SurveyMode::Identified);

        $this->actingAs($this->hr)->putJson(route('tenant.surveys.mode', [$this->tenant, $survey]), ['mode' => 'anonymous'])->assertRedirect();

        workIn($this->tenant);
        expect($survey->refresh()->mode)->toBe(SurveyMode::Anonymous);
    });

    it('does not make anonymous a survey that already asks a number, question by question', function (): void {
        $survey = surveyWith($this->tenant, $this->hr, 'identified-every-extra', SurveyMode::Identified);

        $this->actingAs($this->hr)->putJson(route('tenant.surveys.mode', [$this->tenant, $survey]), ['mode' => 'anonymous'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['definition.sections.0.questions.0.type' => 'Este tipo de pregunta solo está disponible en encuestas identificadas.']);

        expect($survey->refresh()->mode)->toBe(SurveyMode::Identified);
    });

    it('does not change the mode once the survey launched', function (): void {
        $survey = surveyWith($this->tenant, $this->hr, 'anonymous-training', SurveyMode::Anonymous, frozen: true);
        $survey->update(['mode_locked_at' => now()]);

        $this->actingAs($this->hr)->putJson(route('tenant.surveys.mode', [$this->tenant, $survey]), ['mode' => 'identified'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['mode' => 'El modo ya no cambia: la encuesta ya se lanzó. Para usar otro, duplícala.']);

        expect($survey->refresh()->mode)->toBe(SurveyMode::Anonymous);
    });

    it('refuses a mode that does not exist', function (): void {
        $survey = authoredSurvey($this->tenant, $this->hr);

        $this->actingAs($this->hr)->putJson(route('tenant.surveys.mode', [$this->tenant, $survey]), ['mode' => 'confidential'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('mode');
    });
});
