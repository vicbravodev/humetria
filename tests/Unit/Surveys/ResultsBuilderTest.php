<?php

declare(strict_types=1);

use App\Modules\Surveys\Enums\QuestionType;
use App\Modules\Surveys\Support\Definition\Question;
use App\Modules\Surveys\Support\Results\QuestionResult;
use App\Modules\Surveys\Support\Results\QuestionTally;
use App\Modules\Surveys\Support\Results\Thresholds;
use Tests\TestCase;

uses(TestCase::class);

mutates(QuestionTally::class, Thresholds::class, QuestionResult::class);

/** @param  array<string, mixed>  $extra */
function tallyQuestion(QuestionType $type, array $extra = []): Question
{
    return new Question(
        key: 'q_tally001',
        type: $type,
        title: '¿Qué tal?',
        required: false,
        options: $extra['options'] ?? [],
        rows: $extra['rows'] ?? [],
        scaleLabels: $extra['scaleLabels'] ?? null,
        allowOther: $extra['allowOther'] ?? false,
    );
}

it('shows nothing of a question fewer people than the minimum answered, not even how many', function (): void {
    $question = tallyQuestion(QuestionType::SingleChoice, ['options' => ['Sí ayudó', 'No ayudó']]);

    $result = QuestionTally::of($question, ['Sí ayudó', 'Sí ayudó', 'No ayudó', 'Sí ayudó'], 0, Thresholds::at(5));

    expect($result->hidden)->toBeTrue()
        ->and($result->base)->toBeNull()
        ->and($result->options)->toBeNull()
        ->and($result->key)->toBe('q_tally001')
        ->and($result->type)->toBe(QuestionType::SingleChoice)
        ->and($result->title)->toBe('¿Qué tal?');
});

it('counts a choice question from the minimum on, each option with its share', function (): void {
    $question = tallyQuestion(QuestionType::SingleChoice, ['options' => ['Sí ayudó', 'No ayudó', 'No sé']]);

    $result = QuestionTally::of($question, ['Sí ayudó', 'Sí ayudó', 'No ayudó', 'Sí ayudó', 'Sí ayudó', 'No ayudó'], 0, Thresholds::at(5));

    expect($result->hidden)->toBeFalse()
        ->and($result->base)->toBe(6)
        ->and($result->options)->toBe([
            ['label' => 'Sí ayudó', 'count' => 4, 'pct' => 67],
            ['label' => 'No ayudó', 'count' => 2, 'pct' => 33],
            ['label' => 'No sé', 'count' => 0, 'pct' => 0],
        ]);
});

it('counts each option a person marked in a multiple choice, its share out of the people', function (): void {
    $question = tallyQuestion(QuestionType::MultipleChoice, ['options' => ['Video', 'Chat']]);

    $result = QuestionTally::of($question, [['Video'], ['Video', 'Chat'], ['Chat'], ['Video'], ['Video', 'Chat']], 0, Thresholds::at(5));

    expect($result->base)->toBe(5)
        ->and($result->options)->toBe([
            ['label' => 'Video', 'count' => 4, 'pct' => 80],
            ['label' => 'Chat', 'count' => 3, 'pct' => 60],
        ]);
});

it('counts a yes or no question as Sí and No', function (): void {
    $result = QuestionTally::of(tallyQuestion(QuestionType::YesNo), ['yes', 'no', 'yes', 'yes', 'yes'], 0, Thresholds::at(5));

    expect($result->options)->toBe([
        ['label' => 'Sí', 'count' => 4, 'pct' => 80],
        ['label' => 'No', 'count' => 1, 'pct' => 20],
    ]);
});

it('counts «Otra» as one more option where the question allows it', function (): void {
    $question = tallyQuestion(QuestionType::SingleChoice, ['options' => ['A', 'B'], 'allowOther' => true]);

    $result = QuestionTally::of($question, ['A', '__other__'], 0, Thresholds::live());

    expect($result->options)->toBe([
        ['label' => 'A', 'count' => 1, 'pct' => 50],
        ['label' => 'B', 'count' => 0, 'pct' => 0],
        ['label' => 'Otra', 'count' => 1, 'pct' => 50],
    ]);
});

it('follows the minimum it is given', function (): void {
    $question = tallyQuestion(QuestionType::YesNo);
    $seven = array_fill(0, 7, 'yes');

    expect(QuestionTally::of($question, $seven, 0, Thresholds::at(8))->hidden)->toBeTrue()
        ->and(QuestionTally::of($question, [...$seven, 'no'], 0, Thresholds::at(8))->hidden)->toBeFalse();
});

it('shows a live identified question from its first answer, with no minimum, and hides one nobody answered', function (): void {
    $question = tallyQuestion(QuestionType::YesNo);

    expect(QuestionTally::of($question, ['yes'], 0, Thresholds::live())->base)->toBe(1)
        ->and(QuestionTally::of($question, [], 0, Thresholds::live())->hidden)->toBeTrue();
});

it('counts a scale from 1 to 5 with the share that answered 4 or 5 as favorable', function (): void {
    $question = tallyQuestion(QuestionType::Scale, ['scaleLabels' => ['Nada', 'Mucho']]);

    $result = QuestionTally::of($question, [5, 4, 4, 3, 1, 2, 5, 5], 0, Thresholds::at(5));

    expect($result->base)->toBe(8)
        ->and($result->favorable)->toBe(63)
        ->and($result->options)->toBe([
            ['label' => '1', 'count' => 1, 'pct' => 13],
            ['label' => '2', 'count' => 1, 'pct' => 13],
            ['label' => '3', 'count' => 1, 'pct' => 13],
            ['label' => '4', 'count' => 2, 'pct' => 25],
            ['label' => '5', 'count' => 3, 'pct' => 38],
        ]);
});

it('counts a matrix row by row, each with its distribution and favorable, and favorable over all of them', function (): void {
    $question = tallyQuestion(QuestionType::Matrix, ['rows' => ['Claro', 'Útil'], 'scaleLabels' => ['Nada', 'Mucho']]);

    $result = QuestionTally::of($question, [[5, 1], [4, 2], [3, 4], [5, 5], [1, 5]], 0, Thresholds::at(5));

    expect($result->base)->toBe(5)
        ->and($result->favorable)->toBe(60)
        ->and($result->options)->toBeNull()
        ->and($result->matrix)->toBe([
            ['row' => 'Claro', 'distribution' => [20, 0, 20, 20, 40], 'favorable' => 60],
            ['row' => 'Útil', 'distribution' => [20, 20, 0, 20, 40], 'favorable' => 60],
        ]);
});
