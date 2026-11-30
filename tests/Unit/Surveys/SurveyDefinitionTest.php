<?php

declare(strict_types=1);

use App\Modules\Surveys\Enums\QuestionType;
use App\Modules\Surveys\Enums\SurveyMode;
use App\Modules\Surveys\Support\Definition\ApplicationField;
use App\Modules\Surveys\Support\Definition\DefinitionError;
use App\Modules\Surveys\Support\Definition\Question;
use App\Modules\Surveys\Support\Definition\Raw;
use App\Modules\Surveys\Support\Definition\Section;
use App\Modules\Surveys\Support\Definition\SurveyDefinition;
use App\Modules\Surveys\Support\Definition\VisibilityRule;

mutates(SurveyDefinition::class, Section::class, Question::class, VisibilityRule::class, ApplicationField::class, DefinitionError::class, Raw::class, QuestionType::class);

/*
 * The definition's cases live in tests/Fixtures/surveys/definitions, read here and by tests/js/survey-definition.test.ts:
 * the server and the builder cannot disagree on what a valid version is.
 */

/** @return array<string, array<mixed>> */
function surveyDefinitionFixtures(string $kind): array
{
    $fixtures = [];
    foreach (glob(dirname(__DIR__, 2)."/Fixtures/surveys/definitions/{$kind}/*.json") ?: [] as $path) {
        $fixture = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
        $fixtures[basename($path, '.json')] = is_array($fixture) ? $fixture : [];
    }

    return $fixtures;
}

/** @return array<string, string> */
function surveyDefinitionErrors(mixed $raw, SurveyMode $mode): array
{
    try {
        SurveyDefinition::fromArray(is_array($raw) ? $raw : [], $mode);
    } catch (DefinitionError $error) {
        return $error->errors();
    }

    return [];
}

/** @return array<mixed> */
function surveyDefinitionFixture(string $kind, string $name): array
{
    return surveyDefinitionFixtures($kind)[$name];
}

/** @return array<mixed> the definition of a fixture */
function surveyDefinitionRaw(string $kind, string $name): array
{
    $definition = surveyDefinitionFixture($kind, $name)['definition'];

    return is_array($definition) ? $definition : [];
}

function trainingDefinition(): SurveyDefinition
{
    return SurveyDefinition::fromArray(surveyDefinitionRaw('valid', 'anonymous-training'), SurveyMode::Anonymous);
}

it('reads every valid fixture and writes it back unchanged', function (string $name): void {
    $fixture = surveyDefinitionFixture('valid', $name);
    $mode = SurveyMode::from(is_string($fixture['mode']) ? $fixture['mode'] : '');
    $definition = is_array($fixture['definition']) ? $fixture['definition'] : [];

    expect(SurveyDefinition::fromArray($definition, $mode)->toArray())->toBe($definition);
})->with(array_keys(surveyDefinitionFixtures('valid')));

it('rejects every invalid fixture with only its error, at its path', function (string $name): void {
    $fixture = surveyDefinitionFixture('invalid', $name);
    $mode = SurveyMode::from(is_string($fixture['mode']) ? $fixture['mode'] : '');
    $path = is_string($fixture['path']) ? $fixture['path'] : '';

    expect(surveyDefinitionErrors($fixture['definition'], $mode))->toBe([$path => $fixture['message']]);
})->with(array_keys(surveyDefinitionFixtures('invalid')));

it('reads a definition saved before a key existed with that key’s default', function (string $name): void {
    $fixture = surveyDefinitionFixture('legacy', $name);
    $mode = SurveyMode::from(is_string($fixture['mode']) ? $fixture['mode'] : '');

    expect(SurveyDefinition::fromArray(is_array($fixture['definition']) ? $fixture['definition'] : [], $mode)->toArray())->toBe($fixture['canonical']);
})->with(array_keys(surveyDefinitionFixtures('legacy')));

it('keeps number, date and «Otra» to identified surveys', function (): void {
    $definition = surveyDefinitionFixture('valid', 'identified-every-extra')['definition'];

    expect(surveyDefinitionErrors($definition, SurveyMode::Anonymous))->toBe([
        'sections.0.questions.0.type' => 'Este tipo de pregunta solo está disponible en encuestas identificadas.',
        'sections.0.questions.1.type' => 'Este tipo de pregunta solo está disponible en encuestas identificadas.',
        'sections.0.questions.2.allowOther' => '«Otra» solo está disponible en encuestas identificadas.',
        'sections.0.questions.3.allowOther' => '«Otra» solo está disponible en encuestas identificadas.',
    ])->and(surveyDefinitionErrors($definition, SurveyMode::Identified))->toBe([]);
});

it('says which question types each mode allows', function (QuestionType $type, bool $anonymous): void {
    expect($type->allowedIn(SurveyMode::Anonymous))->toBe($anonymous)
        ->and($type->allowedIn(SurveyMode::Identified))->toBeTrue();
})->with([
    [QuestionType::SingleChoice, true],
    [QuestionType::MultipleChoice, true],
    [QuestionType::Scale, true],
    [QuestionType::Matrix, true],
    [QuestionType::Recommend, true],
    [QuestionType::ShortText, true],
    [QuestionType::LongText, true],
    [QuestionType::YesNo, true],
    [QuestionType::Info, true],
    [QuestionType::Number, false],
    [QuestionType::Date, false],
]);

it('shows a section only when its rule holds and the section it reads is shown', function (string $name): void {
    $fixture = surveyDefinitionFixture('valid', $name);
    $definition = SurveyDefinition::fromArray(is_array($fixture['definition']) ? $fixture['definition'] : [], SurveyMode::from(is_string($fixture['mode']) ? $fixture['mode'] : ''));

    foreach (is_array($fixture['visibility']) ? $fixture['visibility'] : [] as $case) {
        expect($definition->visibleSections(is_array($case) && is_array($case['answers']) ? $case['answers'] : []))
            ->toBe(is_array($case) ? $case['visible'] : null);
    }
})->with(array_keys(surveyDefinitionFixtures('valid')));

it('reads its sections, questions, fields and a question by key', function (): void {
    $definition = trainingDefinition();
    $format = $definition->question('q_format01');

    expect(array_map(fn (Section $section): string => $section->key, $definition->sections()))->toBe(['s_intro001', 's_detail01', 's_online01', 's_closing1'])
        ->and(array_map(fn (Question $question): string => $question->key, $definition->questions()))->toBe([
            'q_info0001', 'q_complete', 'q_format01', 'q_clarity1', 'q_matrix01', 'q_nps00001', 'q_tools001', 'q_short001', 'q_long0001',
        ])
        ->and(array_map(fn (ApplicationField $field): array => [$field->key, $field->label], $definition->fields()))->toBe([['f_course01', 'Curso'], ['f_teacher1', 'Instructor']])
        ->and($format?->type)->toBe(QuestionType::SingleChoice)
        ->and($format?->title)->toBe('¿Cuál prefiere?')
        ->and($format?->required)->toBeTrue()
        ->and($format?->options)->toBe(['Presencial', 'En línea', 'Mixto'])
        ->and($format?->allowOther)->toBeFalse()
        ->and($definition->question('q_matrix01')?->rows)->toBe(['El material fue útil', 'El tiempo alcanzó'])
        ->and($definition->question('q_clarity1')?->scaleLabels)->toBe(['Nada de acuerdo', 'Muy de acuerdo'])
        ->and($definition->sections()[1]->title)->toBe('El instructor')
        ->and($definition->sections()[1]->visibleWhen?->questionKey)->toBe('q_complete')
        ->and($definition->sections()[1]->visibleWhen?->equals)->toBe('yes')
        ->and($definition->sections()[0]->visibleWhen)->toBeNull()
        ->and($definition->question('q_missing1'))->toBeNull();
});

it('trims what people write, as resources/js/lib/survey-definition-raw.ts does', function (): void {
    $raw = array_replace_recursive(surveyDefinitionRaw('valid', 'anonymous-training'), [
        'sections' => [0 => ['questions' => [2 => ['title' => "  ¿Cuál prefiere?\n", 'options' => [0 => " Presencial\x0B"]]]]],
        'fields' => [0 => ['label' => "\0Curso\t"]],
    ]);

    expect(SurveyDefinition::fromArray($raw, SurveyMode::Anonymous)->toArray())->toBe(surveyDefinitionRaw('valid', 'anonymous-training'));
});

it('keeps the spaces trim() does not remove', function (): void {
    $raw = array_replace_recursive(surveyDefinitionRaw('valid', 'anonymous-training'), ['fields' => [0 => ['label' => "Curso\u{00A0}"]]]);

    expect(SurveyDefinition::fromArray($raw, SurveyMode::Anonymous)->fields()[0]->label)->toBe("Curso\u{00A0}");
});

it('reads a section title that arrives as null as an empty one', function (): void {
    // ConvertEmptyStringsToNull turns the empty title of a section into null before it reaches the definition.
    $raw = array_replace_recursive(surveyDefinitionRaw('valid', 'anonymous-training'), ['sections' => [3 => ['title' => null]]]);

    expect(SurveyDefinition::fromArray($raw, SurveyMode::Anonymous)->toArray())->toBe(surveyDefinitionRaw('valid', 'anonymous-training'));
});

it('rejects what is not a definition at all', function (array $raw, string $path): void {
    expect(surveyDefinitionErrors($raw, SurveyMode::Anonymous))->toHaveKey($path, 'Formato no válido.');
})->with([
    'sections that are not a list' => [['sections' => 'x', 'fields' => []], 'sections'],
    'fields that are not a list' => [['sections' => surveyDefinitionRaw('valid', 'anonymous-training')['sections'], 'fields' => 'x'], 'fields'],
    'a section that is not an object' => [['sections' => ['x'], 'fields' => []], 'sections.0'],
    'a field that is not an object' => [['sections' => surveyDefinitionRaw('valid', 'anonymous-training')['sections'], 'fields' => ['x']], 'fields.0'],
    'an «Otra» that is neither true nor false' => [array_replace_recursive(surveyDefinitionRaw('valid', 'anonymous-training'), ['sections' => [0 => ['questions' => [2 => ['allowOther' => 'yes']]]]]), 'sections.0.questions.2.allowOther'],
]);

it('compares a question across versions by its key, type, options, «Otra» and rows, not by its wording', function (): void {
    $definition = trainingDefinition();
    $format = $definition->question('q_format01');
    $matrix = $definition->question('q_matrix01');
    $reworded = new Question('q_format01', QuestionType::SingleChoice, '¿Qué formato prefirió?', false, ['Presencial', 'En línea', 'Mixto'], [], null, false);
    $otherOption = new Question('q_format01', QuestionType::SingleChoice, '¿Cuál prefiere?', true, ['Presencial', 'En línea', 'Híbrido'], [], null, false);
    $otherType = new Question('q_format01', QuestionType::MultipleChoice, '¿Cuál prefiere?', true, ['Presencial', 'En línea', 'Mixto'], [], null, false);
    $withOther = new Question('q_format01', QuestionType::SingleChoice, '¿Cuál prefiere?', true, ['Presencial', 'En línea', 'Mixto'], [], null, true);
    $otherKey = new Question('q_format02', QuestionType::SingleChoice, '¿Cuál prefiere?', true, ['Presencial', 'En línea', 'Mixto'], [], null, false);
    $otherRow = new Question('q_matrix01', QuestionType::Matrix, 'Qué tan de acuerdo está', true, [], ['El material fue útil', 'El tiempo no alcanzó'], ['Nada', 'Mucho'], false);
    $relabeled = new Question('q_matrix01', QuestionType::Matrix, 'Qué tan de acuerdo está', true, [], ['El material fue útil', 'El tiempo alcanzó'], ['Poco', 'Bastante'], false);

    expect($format?->comparableWith($reworded))->toBeTrue()
        ->and($format?->comparableWith($otherOption))->toBeFalse()
        ->and($format?->comparableWith($otherType))->toBeFalse()
        ->and($format?->comparableWith($otherKey))->toBeFalse()
        ->and($format?->comparableWith($withOther))->toBeFalse()
        ->and($matrix?->comparableWith($otherRow))->toBeFalse()
        ->and($matrix?->comparableWith($relabeled))->toBeTrue();
});

it('takes the first recommendation as the main question unless one is chosen, and none without either', function (): void {
    $fixture = fn (string $name): SurveyDefinition => SurveyDefinition::fromArray(surveyDefinitionRaw('valid', $name), SurveyMode::Anonymous);

    expect($fixture('main-default-recommend-goal-floor')->mainQuestion()?->key)->toBe('q_nps00001')
        ->and($fixture('main-default-recommend-goal-floor')->goal())->toBe(-100)
        ->and($fixture('main-recommend-goal-ceiling')->mainQuestion()?->key)->toBe('q_nps00002')
        ->and($fixture('main-matrix-goal-ceiling')->mainQuestion()?->key)->toBe('q_matrix01')
        ->and($fixture('main-matrix-goal-ceiling')->goal())->toBe(100)
        ->and($fixture('required-field')->mainQuestion())->toBeNull()
        ->and($fixture('required-field')->goal())->toBeNull();
});
