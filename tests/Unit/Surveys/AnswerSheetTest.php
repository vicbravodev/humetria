<?php

declare(strict_types=1);

use App\Modules\Surveys\Enums\SurveyMode;
use App\Modules\Surveys\Support\AnswerSheet;
use App\Modules\Surveys\Support\CheckedAnswers;
use App\Modules\Surveys\Support\Definition\SurveyDefinition;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class);

mutates(AnswerSheet::class, CheckedAnswers::class);

/**
 * @param  array<string, mixed>  $extra
 * @return array<string, mixed>
 */
function sheetQuestion(string $key, string $type, bool $required = false, array $extra = []): array
{
    return ['key' => $key, 'type' => $type, 'title' => 'Pregunta', 'required' => $required, ...$extra];
}

/** One identified section with a question of every type, none required unless said. */
function everyTypeSheet(bool $required = false): SurveyDefinition
{
    return SurveyDefinition::fromArray(['sections' => [[
        'key' => 's_every001',
        'title' => '',
        'visibleWhen' => null,
        'questions' => [
            sheetQuestion('q_single01', 'single_choice', $required, ['options' => ['Ventas', 'Operación'], 'allowOther' => false]),
            sheetQuestion('q_single02', 'single_choice', $required, ['options' => ['Ventas', 'Operación'], 'allowOther' => true]),
            sheetQuestion('q_multi001', 'multiple_choice', $required, ['options' => ['Video', 'Chat', 'Foro'], 'allowOther' => false]),
            sheetQuestion('q_multi002', 'multiple_choice', $required, ['options' => ['Video', 'Chat', 'Foro'], 'allowOther' => true]),
            sheetQuestion('q_scale001', 'scale', $required, ['scaleLabels' => ['Nada', 'Mucho']]),
            sheetQuestion('q_matrix01', 'matrix', $required, ['rows' => ['Uno', 'Dos'], 'scaleLabels' => ['Nada', 'Mucho']]),
            sheetQuestion('q_nps00001', 'recommend', $required),
            sheetQuestion('q_short001', 'short_text', $required),
            sheetQuestion('q_long0001', 'long_text', $required),
            sheetQuestion('q_yesno001', 'yes_no', $required),
            sheetQuestion('q_number01', 'number', $required),
            sheetQuestion('q_date0001', 'date', $required),
            sheetQuestion('q_info0001', 'info'),
        ],
    ]], 'fields' => []], SurveyMode::Identified);
}

function trainingSheet(): SurveyDefinition
{
    $fixture = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/Fixtures/surveys/definitions/valid/anonymous-training.json'), true, flags: JSON_THROW_ON_ERROR);
    $definition = is_array($fixture) && is_array($fixture['definition']) ? $fixture['definition'] : [];

    return SurveyDefinition::fromArray($definition, SurveyMode::Anonymous);
}

/** @return array<array-key, mixed> the messages by `answers.<question_key>` */
function sheetErrors(SurveyDefinition $definition, mixed $answers): array
{
    try {
        AnswerSheet::check($definition, is_array($answers) ? $answers : []);
    } catch (ValidationException $exception) {
        return $exception->errors();
    }

    return [];
}

/** The error of one answer of the every-type sheet, or null when it is accepted. */
function sheetError(string $key, mixed $answer): mixed
{
    $messages = sheetErrors(everyTypeSheet(), [$key => $answer])["answers.{$key}"] ?? null;

    return is_array($messages) ? $messages[0] : null;
}

describe('a full set of answers', function (): void {
    it('keeps the values apart from the texts', function (): void {
        $checked = AnswerSheet::check(trainingSheet(), [
            'q_complete' => 'yes',
            'q_format01' => 'En línea',
            'q_clarity1' => 4,
            'q_matrix01' => [3, 5],
            'q_nps00001' => 9,
            'q_tools001' => ['Video', 'Chat'],
            'q_short001' => ' Más práctica ',
            'q_long0001' => 'Todo bien',
        ]);

        expect($checked->values)->toBe([
            'q_complete' => 'yes',
            'q_format01' => 'En línea',
            'q_clarity1' => 4,
            'q_matrix01' => [3, 5],
            'q_nps00001' => 9,
            'q_tools001' => ['Video', 'Chat'],
        ])->and($checked->texts)->toBe(['q_short001' => 'Más práctica', 'q_long0001' => 'Todo bien']);
    });

    it('keeps «Otra» as a mark among the values and its text among the texts', function (): void {
        $checked = AnswerSheet::check(everyTypeSheet(), [
            'q_single02' => ['other' => ' Recursos humanos '],
            'q_multi002' => ['Chat', ['other' => 'Correo']],
            'q_number01' => 3.5,
            'q_date0001' => '2026-11-28',
        ]);

        expect($checked->values)->toBe([
            'q_single02' => AnswerSheet::OTHER,
            'q_multi002' => ['Chat', AnswerSheet::OTHER],
            'q_number01' => 3.5,
            'q_date0001' => '2026-11-28',
        ])->and($checked->texts)->toBe(['q_single02' => 'Recursos humanos', 'q_multi002' => 'Correo']);
    });
});

describe('required questions', function (): void {
    it('demands the required questions of the sections shown', function (): void {
        expect(sheetErrors(trainingSheet(), []))->toBe([
            'answers.q_complete' => ['Esta pregunta es obligatoria.'],
            'answers.q_format01' => ['Esta pregunta es obligatoria.'],
        ]);
    });

    it('does not demand the questions of a hidden section and drops what came for it', function (): void {
        $checked = AnswerSheet::check(trainingSheet(), [
            'q_complete' => 'no',
            'q_format01' => 'Presencial',
            'q_clarity1' => 5,
            'q_nps00001' => 99,
            'q_tools001' => ['Video'],
        ]);

        expect($checked->values)->toBe(['q_complete' => 'no', 'q_format01' => 'Presencial'])
            ->and($checked->texts)->toBe([]);
    });

    it('drops answers to info blocks and to questions the version does not have', function (): void {
        $checked = AnswerSheet::check(everyTypeSheet(), ['q_info0001' => 'Leído', 'q_unknown1' => 3, 'q_yesno001' => 'yes']);

        expect($checked->values)->toBe(['q_yesno001' => 'yes']);
    });

    it('takes a blank answer for no answer', function (mixed $blank): void {
        $errors = sheetErrors(everyTypeSheet(true), array_fill_keys(['q_single01', 'q_multi001', 'q_matrix01', 'q_short001', 'q_long0001', 'q_date0001'], $blank));

        $required = ['q_single01', 'q_single02', 'q_multi001', 'q_multi002', 'q_scale001', 'q_matrix01', 'q_nps00001', 'q_short001', 'q_long0001', 'q_yesno001', 'q_number01', 'q_date0001'];

        expect($errors)->toBe(array_fill_keys(array_map(fn (string $key): string => "answers.{$key}", $required), ['Esta pregunta es obligatoria.']));
    })->with(['null' => [null], 'empty text' => ['   '], 'empty list' => [[]]]);

    it('stores a blank text of an optional question as absent', function (): void {
        $checked = AnswerSheet::check(everyTypeSheet(), ['q_short001' => '  ', 'q_long0001' => '', 'q_multi001' => []]);

        expect($checked->values)->toBe([])->and($checked->texts)->toBe([]);
    });
});

describe('ranges', function (): void {
    it('accepts a recommendation from 0 to 10', function (mixed $answer, ?string $error): void {
        expect(sheetError('q_nps00001', $answer))->toBe($error);
    })->with([
        [0, null], [10, null],
        [-1, 'Elija un valor de 0 a 10.'], [11, 'Elija un valor de 0 a 10.'], [5.5, 'Elija un valor de 0 a 10.'],
        ['5', 'Elija un valor de 0 a 10.'], [true, 'Elija un valor de 0 a 10.'],
    ]);

    it('accepts a scale from 1 to 5', function (mixed $answer, ?string $error): void {
        expect(sheetError('q_scale001', $answer))->toBe($error);
    })->with([
        [1, null], [5, null],
        [0, 'Elija un valor de 1 a 5.'], [6, 'Elija un valor de 1 a 5.'], ['3', 'Elija un valor de 1 a 5.'], [2.0, 'Elija un valor de 1 a 5.'],
    ]);

    it('takes a number or a real date only', function (string $key, mixed $answer, ?string $error): void {
        expect(sheetError($key, $answer))->toBe($error);
    })->with([
        ['q_number01', 7, null], ['q_number01', -2.25, null],
        ['q_number01', '7', 'Escriba un número.'], ['q_number01', true, 'Escriba un número.'], ['q_number01', INF, 'Escriba un número.'],
        ['q_date0001', '2028-02-29', null],
        ['q_date0001', '2026-02-30', 'Escriba una fecha válida.'], ['q_date0001', "2026-11-28\n", 'Escriba una fecha válida.'], ['q_date0001', '28/11/2026', 'Escriba una fecha válida.'], ['q_date0001', 20261128, 'Escriba una fecha válida.'],
    ]);

    it('keeps a number within «Desde» and «Hasta», each end included', function (?float $min, ?float $max, int|float $answer, ?string $error): void {
        $definition = SurveyDefinition::fromArray(['sections' => [[
            'key' => 's_every001', 'title' => '', 'visibleWhen' => null,
            'questions' => [sheetQuestion('q_number01', 'number', extra: ['min' => $min, 'max' => $max])],
        ]], 'fields' => []], SurveyMode::Identified);

        expect(sheetErrors($definition, ['q_number01' => $answer]))->toBe($error === null ? [] : ['answers.q_number01' => [$error]]);
    })->with([
        'the least' => [18.0, 65.0, 18, null],
        'the most' => [18.0, 65.0, 65, null],
        'under the least' => [18.0, 65.0, 17.5, 'Escriba un número de 18 a 65.'],
        'over the most' => [18.0, 65.0, 65.5, 'Escriba un número de 18 a 65.'],
        'only a least, met' => [0.5, null, 0.5, null],
        'only a least, missed' => [0.5, null, 0.25, 'Escriba un número de 0.5 o más.'],
        'only a most, met' => [null, 10.0, -3, null],
        'only a most, missed' => [null, 10.0, 11, 'Escriba un número de 10 o menos.'],
        'the one number both ends allow' => [3.0, 3.0, 3, null],
        'beside the one number' => [3.0, 3.0, 4, 'Escriba el número 3.'],
    ]);

    it('answers yes or no', function (mixed $answer, ?string $error): void {
        expect(sheetError('q_yesno001', $answer))->toBe($error);
    })->with([['yes', null], ['no', null], ['sí', 'Responda sí o no.'], [true, 'Responda sí o no.']]);
});

describe('matrix and choices', function (): void {
    it('demands one value from 1 to 5 per row of a matrix', function (mixed $answer, ?string $error): void {
        expect(sheetError('q_matrix01', $answer))->toBe($error);
    })->with([
        [[1, 5], null],
        [[3], 'Responda cada afirmación con un valor de 1 a 5.'],
        [[3, null], 'Responda cada afirmación con un valor de 1 a 5.'],
        [[3, 6], 'Responda cada afirmación con un valor de 1 a 5.'],
        [[0, 3], 'Responda cada afirmación con un valor de 1 a 5.'],
        [['3', 4], 'Responda cada afirmación con un valor de 1 a 5.'],
        [[3, 4, 5], 'Responda cada afirmación con un valor de 1 a 5.'],
        [['Uno' => 3, 'Dos' => 4], 'Responda cada afirmación con un valor de 1 a 5.'],
        [4, 'Responda cada afirmación con un valor de 1 a 5.'],
    ]);

    it('takes one of the options in a single choice', function (string $key, mixed $answer, ?string $error): void {
        expect(sheetError($key, $answer))->toBe($error);
    })->with([
        ['q_single01', 'Ventas', null],
        ['q_single01', 'ventas', 'Elija una de las opciones.'],
        ['q_single01', ['Ventas'], 'Elija una de las opciones.'],
        ['q_single01', 3, 'Elija una de las opciones.'],
        ['q_single01', ['other' => 'Recursos humanos'], 'Esta pregunta no acepta «Otra».'],
        ['q_single02', ['other' => '  '], 'Escriba su respuesta en «Otra».'],
        // ConvertEmptyStringsToNull turns an empty «Otra» into null before it gets here.
        ['q_single02', ['other' => null], 'Escriba su respuesta en «Otra».'],
        ['q_single02', ['other' => 5], 'Escriba su respuesta en «Otra».'],
        ['q_single02', ['other' => str_repeat('é', 201)], 'Use como máximo 200 caracteres.'],
        ['q_single02', ['other' => str_repeat('é', 200)], null],
    ]);

    it('takes distinct options in a multiple choice', function (string $key, mixed $answer, ?string $error): void {
        expect(sheetError($key, $answer))->toBe($error);
    })->with([
        ['q_multi001', ['Video', 'Foro'], null],
        ['q_multi001', ['Video', 'Video'], 'No repita opciones.'],
        ['q_multi001', ['Video', 'Teléfono'], 'Elija una de las opciones.'],
        ['q_multi001', 'Video', 'Elija una de las opciones.'],
        ['q_multi001', ['a' => 'Video'], 'Elija una de las opciones.'],
        ['q_multi001', ['Video', ['other' => 'Correo']], 'Esta pregunta no acepta «Otra».'],
        ['q_multi002', [['other' => 'Correo'], ['other' => 'Fax']], 'No repita opciones.'],
        ['q_multi002', ['Video', ['other' => '']], 'Escriba su respuesta en «Otra».'],
    ]);
});

describe('texts', function (): void {
    it('limits a short text to 200 characters and a long one to 2000', function (string $key, mixed $answer, ?string $error): void {
        expect(sheetError($key, $answer))->toBe($error);
    })->with([
        ['q_short001', str_repeat('ñ', 200), null],
        ['q_short001', str_repeat('ñ', 201), 'Use como máximo 200 caracteres.'],
        ['q_short001', ' '.str_repeat('ñ', 200).' ', null],
        ['q_long0001', str_repeat('ñ', 2000), null],
        ['q_long0001', str_repeat('ñ', 2001), 'Use como máximo 2000 caracteres.'],
        ['q_short001', 5, 'Escriba su respuesta.'],
    ]);
});
