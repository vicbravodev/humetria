<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

/**
 * What the acta of a week's answer freezes (spec «Firma por documento» §8; criterio 5.2): the week as the person read it, day
 * by day with its marks and the hours counted, its version (WeekDigest), and what they answered, with their reason when they
 * dispute it. Only what PersonWeek gives, so the same week always reads the same: no clock, no ids, no position.
 */
final class WeekAnswerText
{
    private const array WEEKDAYS = ['Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'];

    private const array MARKS = ['start' => 'Entrada', 'break_start' => 'Salida a comer', 'break_end' => 'Regreso de comer', 'end' => 'Salida'];

    private const array ABSENCES = ['vacation' => 'vacaciones', 'leave' => 'permiso'];

    /**
     * @param  array{name: string, week: array{start: string, end: string}, digest: string, days: array<int, array<string, mixed>>, summary: array<string, mixed>}  $week
     * @param  array{answer: 'confirm'|'dispute', reason: string|null, digest: string}  $answer
     */
    public static function of(array $week, array $answer): string
    {
        $days = array_map(self::day(...), array_values($week['days']), array_keys(array_values($week['days'])));
        $summary = $week['summary'];
        $said = $answer['answer'] === 'confirm'
            ? 'Confirmo que este es el registro de mi jornada de esa semana.'
            : "Objeto el registro de mi jornada de esa semana. Mi motivo: {$answer['reason']}";

        return implode("\n", [
            "Registro de jornada de {$week['name']}",
            "Semana del {$week['week']['start']} al {$week['week']['end']}",
            '',
            ...$days,
            '',
            'Horas ordinarias: '.self::hours($summary['ordinaryMinutes'] ?? 0).'. Horas extra: '.self::hours($summary['overtimeMinutes'] ?? 0)
                .' (dobles '.self::hours($summary['doubleMinutes'] ?? 0).', triples '.self::hours($summary['tripleMinutes'] ?? 0).'). En día de descanso: '.self::hours($summary['restDayMinutes'] ?? 0).'.',
            "Versión de la semana: {$answer['digest']}",
            '',
            $said,
        ]);
    }

    /** @param  array<string, mixed>  $day */
    private static function day(array $day, int $offset): string
    {
        $marks = is_array($day['marks'] ?? null) ? array_map(self::mark(...), array_values(array_filter($day['marks'], is_array(...)))) : [];
        $absence = self::ABSENCES[is_string($day['absence'] ?? null) ? $day['absence'] : ''] ?? null;
        $date = is_string($day['date'] ?? null) ? $day['date'] : '';

        return self::WEEKDAYS[$offset].' '.$date.': '.($marks === [] ? 'sin marcas' : implode(', ', $marks)).($absence === null ? '' : " · {$absence}");
    }

    /** @param  array<mixed>  $mark */
    private static function mark(array $mark): string
    {
        $type = is_string($mark['type'] ?? null) ? $mark['type'] : '';
        $time = is_string($mark['time'] ?? null) ? $mark['time'] : '';
        $clock = is_string($mark['clock'] ?? null) ? " · hora de {$mark['clock']}" : '';

        return (self::MARKS[$type] ?? $type).' '.$time.(($mark['nextDay'] ?? false) === true ? ' del día siguiente' : '').$clock.(($mark['corrected'] ?? false) === true ? ' (corregida)' : '');
    }

    private static function hours(mixed $minutes): string
    {
        $minutes = is_int($minutes) ? $minutes : 0;

        return sprintf('%d:%02d', intdiv($minutes, 60), $minutes % 60);
    }
}
