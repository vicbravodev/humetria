<?php

declare(strict_types=1);

use App\Modules\Surveys\Enums\QuestionType;
use App\Modules\Surveys\Support\AnswerText;
use App\Modules\Surveys\Support\Definition\Question;

mutates(AnswerText::class);

/*
 * What one person answered to one question of an identified survey, written out for the view by person.
 */

function answerQuestion(QuestionType $type, array $options = [], array $rows = [], bool $other = false): Question
{
    return new Question('q_question', $type, 'Pregunta', false, $options, $rows, null, $other);
}

it('writes each type of answer as it reads', function (QuestionType $type, mixed $value, ?string $text, array $options = [], array $rows = []): void {
    expect(AnswerText::of(answerQuestion($type, $options, $rows), ['q_question' => $value]))->toBe($text);
})->with([
    'a scale' => [QuestionType::Scale, 4, '4 de 5'],
    'a recommendation' => [QuestionType::Recommend, 9, '9 de 10'],
    'a recommendation of zero' => [QuestionType::Recommend, 0, '0 de 10'],
    'a yes' => [QuestionType::YesNo, 'yes', 'Sí'],
    'a no' => [QuestionType::YesNo, 'no', 'No'],
    'one choice' => [QuestionType::SingleChoice, 'Tal vez', 'Tal vez', ['Sí', 'Tal vez']],
    'several choices' => [QuestionType::MultipleChoice, ['Manejo de cargas', 'Primeros auxilios'], 'Manejo de cargas, Primeros auxilios', ['Manejo de cargas', 'Primeros auxilios']],
    'a matrix' => [QuestionType::Matrix, [4, 5], 'Domina el tema: 4 · Resuelve dudas: 5', [], ['Domina el tema', 'Resuelve dudas']],
    'a text' => [QuestionType::LongText, 'Más práctica', 'Más práctica'],
    'a number' => [QuestionType::Number, 12, '12'],
    'a date' => [QuestionType::Date, '2026-11-21', '21 de noviembre de 2026'],
    'nothing' => [QuestionType::Scale, null, null],
]);

it('writes «Otra» with what the person wrote, alone or among other choices', function (): void {
    $single = answerQuestion(QuestionType::SingleChoice, ['Sí', 'No'], other: true);
    $multiple = answerQuestion(QuestionType::MultipleChoice, ['Correo', 'WhatsApp'], other: true);

    expect(AnswerText::of($single, ['q_question' => '__other__', 'q_question.other' => 'Por teléfono']))->toBe('Otra: Por teléfono')
        ->and(AnswerText::of($multiple, ['q_question' => ['Correo', '__other__'], 'q_question.other' => 'Por teléfono']))->toBe('Correo, Otra: Por teléfono')
        ->and(AnswerText::of($single, ['q_question' => '__other__']))->toBe('Otra');
});

it('leaves a question nobody answered, or a value of another shape, blank', function (): void {
    expect(AnswerText::of(answerQuestion(QuestionType::Scale), []))->toBeNull()
        ->and(AnswerText::of(answerQuestion(QuestionType::Scale), ['q_question' => ['x']]))->toBeNull()
        ->and(AnswerText::of(answerQuestion(QuestionType::Date), ['q_question' => 'mañana']))->toBeNull();
});
