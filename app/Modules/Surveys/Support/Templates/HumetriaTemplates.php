<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Support\Templates;

use App\Modules\Surveys\Enums\QuestionType;
use App\Modules\Surveys\Enums\SurveyMode;

/**
 * The starting surveys of Humetria, in code: using one makes a survey of the company's own, version 1 a draft with this
 * definition, in the exact shape SurveyDefinition::toArray() keeps (HumetriaTemplatesTest holds them to it).
 */
final class HumetriaTemplates
{
    private const array AGREEMENT = ['Nada de acuerdo', 'Muy de acuerdo'];

    /** @return array<string, array{name: string, mode: SurveyMode, definition: array<string, mixed>}> */
    public static function all(): array
    {
        return [
            'training' => self::template('Satisfacción de capacitación', SurveyMode::Anonymous, [
                self::section('s_course01', 'El curso', [
                    self::scale('q_content1', 'El contenido del curso es útil para mi trabajo'),
                    self::matrix('q_teacher1', 'Sobre el instructor', ['Dominaba el tema', 'Explicó con claridad', 'Resolvió las dudas']),
                    self::choice('q_length01', '¿Cómo fue la duración del curso?', ['Corta', 'Adecuada', 'Larga']),
                    self::plain('q_nps00001', QuestionType::Recommend, '¿Qué tan probable es que recomiende este curso a un compañero?', true),
                    self::plain('q_improve1', QuestionType::LongText, '¿Qué mejoraría del curso?', false),
                ]),
            ], ['f_course01' => 'Curso', 'f_teacher1' => 'Instructor', 'f_client01' => 'Empresa cliente'], ['q_nps00001', 50]),
            'event' => self::template('Evaluación de evento', SurveyMode::Anonymous, [
                self::section('s_event001', 'El evento', [
                    self::scale('q_overall1', 'En general, el evento me gustó'),
                    self::matrix('q_organiz1', 'Sobre la organización', ['El lugar', 'El horario', 'La comida', 'Las actividades']),
                    self::plain('q_again001', QuestionType::YesNo, '¿Le gustaría asistir a otro evento como este?', true),
                    self::plain('q_comment1', QuestionType::LongText, 'Comentarios', false),
                ]),
            ], ['f_event001' => 'Evento']),
            'cafeteria' => self::template('Satisfacción del comedor', SurveyMode::Anonymous, [
                self::section('s_food0001', 'El comedor', [
                    self::matrix('q_quality1', 'Qué tan de acuerdo está', ['La comida tiene buen sabor', 'Las porciones son suficientes', 'El menú es variado', 'El comedor está limpio']),
                    self::choice('q_wait0001', '¿Cuánto espera para recibir su comida?', ['Menos de 5 minutos', 'De 5 a 15 minutos', 'Más de 15 minutos']),
                    self::plain('q_suggest1', QuestionType::ShortText, '¿Qué platillo le gustaría que se agregara al menú?', false),
                ]),
            ], []),
            'transport' => self::template('Transporte de personal', SurveyMode::Anonymous, [
                self::section('s_route001', 'Su traslado', [
                    self::plain('q_uses0001', QuestionType::YesNo, '¿Usa el transporte de la empresa?', true),
                ]),
                self::section('s_ride0001', 'El servicio', [
                    self::scale('q_ontime01', 'El transporte pasa a tiempo'),
                    self::scale('q_safety01', 'Viajo con seguridad en el transporte'),
                    self::plain('q_comment1', QuestionType::LongText, '¿Qué mejoraría del servicio?', false),
                ], ['questionKey' => 'q_uses0001', 'equals' => 'yes']),
            ], ['f_route001' => 'Ruta']),
            'onboarding_30' => self::template('Bienvenida a los 30 días', SurveyMode::Identified, [
                self::section('s_start001', 'Su primer mes', [
                    self::scale('q_welcome1', 'Desde el primer día me sentí parte del equipo'),
                    self::plain('q_tools001', QuestionType::YesNo, '¿Recibió a tiempo lo necesario para trabajar (equipo, accesos, uniforme)?', true),
                    self::matrix('q_clear001', 'Qué tan de acuerdo está', ['Sé lo que se espera de mí', 'Mi jefe me ha acompañado', 'Conozco a mi equipo']),
                    self::plain('q_help0001', QuestionType::LongText, '¿Qué le habría ayudado en su primer mes?', false),
                ]),
            ], []),
            'exit' => self::template('Entrevista de salida', SurveyMode::Identified, [
                self::section('s_leave001', 'Su salida', [
                    self::choice('q_reason01', '¿Cuál es el motivo principal de su salida?', ['Mejor oferta económica', 'Crecimiento profesional', 'Ambiente de trabajo', 'Horario', 'Motivos personales'], allowOther: true),
                    self::plain('q_return01', QuestionType::YesNo, '¿Volvería a trabajar con nosotros?', true),
                    self::plain('q_nps00001', QuestionType::Recommend, '¿Qué tan probable es que recomiende la empresa como lugar de trabajo?', true),
                    self::plain('q_better01', QuestionType::LongText, '¿Qué podríamos mejorar?', false),
                ]),
            ], []),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $sections
     * @param  array<string, string>  $fields  label by key
     * @param  array{string|null, int|null}  $main  the main question (null: the first recommendation) and its goal
     * @return array{name: string, mode: SurveyMode, definition: array<string, mixed>}
     */
    private static function template(string $name, SurveyMode $mode, array $sections, array $fields, array $main = [null, null]): array
    {
        $fields = array_map(fn (string $key, string $label): array => ['key' => $key, 'label' => $label, 'required' => false], array_keys($fields), $fields);

        return ['name' => $name, 'mode' => $mode, 'definition' => ['sections' => $sections, 'fields' => $fields, 'mainQuestionKey' => $main[0], 'goal' => $main[1]]];
    }

    /**
     * @param  list<array<string, mixed>>  $questions
     * @param  array{questionKey: string, equals: string}|null  $visibleWhen
     * @return array<string, mixed>
     */
    private static function section(string $key, string $title, array $questions, ?array $visibleWhen = null): array
    {
        return ['key' => $key, 'title' => $title, 'visibleWhen' => $visibleWhen, 'questions' => $questions];
    }

    /** @return array<string, mixed> */
    private static function plain(string $key, QuestionType $type, string $title, bool $required): array
    {
        return ['key' => $key, 'type' => $type->value, 'title' => $title, 'required' => $required];
    }

    /** @return array<string, mixed> */
    private static function scale(string $key, string $title): array
    {
        return [...self::plain($key, QuestionType::Scale, $title, true), 'scaleLabels' => self::AGREEMENT];
    }

    /**
     * @param  list<string>  $rows
     * @return array<string, mixed>
     */
    private static function matrix(string $key, string $title, array $rows): array
    {
        return [...self::plain($key, QuestionType::Matrix, $title, true), 'rows' => $rows, 'scaleLabels' => self::AGREEMENT];
    }

    /**
     * @param  list<string>  $options
     * @return array<string, mixed>
     */
    private static function choice(string $key, string $title, array $options, bool $allowOther = false): array
    {
        return [...self::plain($key, QuestionType::SingleChoice, $title, true), 'options' => $options, 'allowOther' => $allowOther];
    }
}
