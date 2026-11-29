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

/** @return list<int> $n scores: half promoters (9–10), a fifth passives (7–8), the rest detractors (0–6) */
function recommendScores(int $n): array
{
    $promoters = intdiv($n, 2);
    $passives = intdiv($n, 5);

    return [...array_fill(0, $promoters, 10), ...array_fill(0, $passives, 8), ...array_fill(0, $n - $promoters - $passives, 3)];
}

it('gives only the distribution of a recommendation under 30 answers, and the index from 30 on', function (): void {
    $question = tallyQuestion(QuestionType::Recommend);

    $under = QuestionTally::of($question, recommendScores(29), 0, Thresholds::at(5));
    $enough = QuestionTally::of($question, recommendScores(30), 0, Thresholds::at(5));

    expect($under->base)->toBe(29)
        ->and($under->recommend)->toBeNull()
        ->and(array_column($under->options ?? [], 'label'))->toBe(['0', '1', '2', '3', '4', '5', '6', '7', '8', '9', '10'])
        ->and(array_column($under->options ?? [], 'count'))->toBe([0, 0, 0, 10, 0, 0, 0, 0, 5, 0, 14])
        ->and($enough->recommend)->toBe(['score' => 20, 'promoters' => 50, 'passives' => 20, 'detractors' => 30])
        ->and($enough->options)->not->toBeNull();
});

it('takes 6 as a detractor, 7 and 8 as passives and 9 as a promoter', function (): void {
    $scores = [...array_fill(0, 10, 6), ...array_fill(0, 10, 7), ...array_fill(0, 5, 8), ...array_fill(0, 5, 9)];

    $result = QuestionTally::of(tallyQuestion(QuestionType::Recommend), $scores, 0, Thresholds::at(5));

    expect($result->recommend)->toBe(['score' => -17, 'promoters' => 17, 'passives' => 50, 'detractors' => 33]);
});

it('gives an identified recommendation its index live, however few answered', function (): void {
    $result = QuestionTally::of(tallyQuestion(QuestionType::Recommend), [10, 2], 0, Thresholds::live());

    expect($result->recommend)->toBe(['score' => 0, 'promoters' => 50, 'passives' => 0, 'detractors' => 50]);
});

it('counts the open texts of a question only from 10 on, and never says how many under that', function (QuestionType $type): void {
    $question = tallyQuestion($type);

    $under = QuestionTally::of($question, [], 9, Thresholds::at(5));
    $enough = QuestionTally::of($question, [], 10, Thresholds::at(5));

    expect($under->hidden)->toBeTrue()
        ->and($under->textCount)->toBeNull()
        ->and($enough->hidden)->toBeFalse()
        ->and($enough->textCount)->toBe(10)
        ->and($enough->base)->toBe(10)
        ->and($enough->options)->toBeNull();
})->with([QuestionType::ShortText, QuestionType::LongText]);

it('asks the texts for the minimum per group too when it is over 10', function (): void {
    $question = tallyQuestion(QuestionType::LongText);

    expect(QuestionTally::of($question, [], 11, Thresholds::at(12))->hidden)->toBeTrue()
        ->and(QuestionTally::of($question, [], 12, Thresholds::at(12))->textCount)->toBe(12);
});

it('follows a higher floor of texts and of the index from the environment', function (): void {
    config(['surveys.min_comments' => 15, 'surveys.min_recommend' => 40]);

    expect(QuestionTally::of(tallyQuestion(QuestionType::ShortText), [], 14, Thresholds::at(5))->hidden)->toBeTrue()
        ->and(QuestionTally::of(tallyQuestion(QuestionType::Recommend), recommendScores(39), 0, Thresholds::at(5))->recommend)->toBeNull()
        ->and(QuestionTally::of(tallyQuestion(QuestionType::Recommend), recommendScores(40), 0, Thresholds::at(5))->recommend)->not->toBeNull();
});

it('shows the identified texts live from the first one', function (): void {
    expect(QuestionTally::of(tallyQuestion(QuestionType::ShortText), [], 1, Thresholds::live())->textCount)->toBe(1);
});

it('gives only how many answered an identified number or date: each answer is read by person', function (QuestionType $type, array $values): void {
    $result = QuestionTally::of(tallyQuestion($type), $values, 0, Thresholds::live());

    expect($result->base)->toBe(2)
        ->and($result->options)->toBeNull()
        ->and($result->favorable)->toBeNull();
})->with([
    [QuestionType::Number, [3, 4.5]],
    [QuestionType::Date, ['2027-01-01', '2027-02-01']],
]);
