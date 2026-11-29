<?php

declare(strict_types=1);

use App\Modules\Surveys\Enums\QuestionType;
use App\Modules\Surveys\Enums\SurveyMode;
use App\Modules\Surveys\Support\Definition\ApplicationField;
use App\Modules\Surveys\Support\Definition\Question;
use App\Modules\Surveys\Support\Definition\SurveyDefinition;
use App\Modules\Surveys\Support\Templates\HumetriaTemplates;

it('offers the six starting surveys of Humetria', function (): void {
    expect(array_keys(HumetriaTemplates::all()))->toBe(['training', 'event', 'cafeteria', 'transport', 'onboarding_30', 'exit']);
});

it('writes each template in the exact shape a version keeps, valid in its own mode', function (string $key): void {
    $template = HumetriaTemplates::all()[$key];

    expect($template['name'])->not->toBe('')
        ->and(SurveyDefinition::fromArray($template['definition'], $template['mode'])->toArray())->toBe($template['definition']);
})->with(['training', 'event', 'cafeteria', 'transport', 'onboarding_30', 'exit']);

it('makes the training survey anonymous, with a recommendation index and the fields of each course', function (): void {
    $template = HumetriaTemplates::all()['training'];
    $definition = SurveyDefinition::fromArray($template['definition'], $template['mode']);

    expect($template['mode'])->toBe(SurveyMode::Anonymous)
        ->and(array_map(fn (Question $question): QuestionType => $question->type, $definition->questions()))->toContain(QuestionType::Recommend)
        ->and(array_map(fn (ApplicationField $field): string => $field->label, $definition->fields()))->toBe(['Curso', 'Instructor', 'Empresa cliente'])
        ->and($template['definition']['mainQuestionKey'])->toBe('q_nps00001')
        ->and($definition->mainQuestion()?->key)->toBe('q_nps00001')
        ->and($definition->goal())->toBe(50);
});

it('keeps «Otra» in the exit interview, which is identified', function (): void {
    $template = HumetriaTemplates::all()['exit'];

    expect($template['mode'])->toBe(SurveyMode::Identified)
        ->and(array_filter(SurveyDefinition::fromArray($template['definition'], $template['mode'])->questions(), fn (Question $question): bool => $question->allowOther))->not->toBeEmpty();
});
