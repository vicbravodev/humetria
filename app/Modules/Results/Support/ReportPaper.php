<?php

declare(strict_types=1);

namespace App\Modules\Results\Support;

/**
 * What the printed 7.7 report reads from the report the screen gets (ReportBuilder), in the same words and order as
 * lib/report.ts, lib/report-findings.ts and lib/results.ts: both rank with the same rule, so paper and screen name the same
 * groups. It never reads anything else, so the minimum per group is already applied: what the screen hides is not here.
 *
 * A group is `{key, label, category, levels}`; `levels` counts the questionnaires from Nulo to Muy alto.
 */
final class ReportPaper
{
    /** What each domain of Guías II and III looks at, in a line. */
    private const array DOMAIN_DESCRIPTIONS = [
        'environment_conditions' => 'Condiciones peligrosas, deficientes o insalubres del lugar de trabajo.',
        'workload' => 'Cantidad y ritmo del trabajo, y su exigencia mental, emocional y de responsabilidad.',
        'lack_of_control' => 'Qué tanto decide cada persona sobre su trabajo, y si puede capacitarse y crecer.',
        'work_day' => 'Jornadas extensas: horas extra y trabajo en días de descanso.',
        'work_family' => 'Qué tanto invade el trabajo el tiempo personal y familiar.',
        'leadership' => 'Cómo dirige el jefe inmediato: claridad de funciones, apoyo y trato.',
        'relations' => 'El trato y la colaboración entre compañeros, y con quienes se supervisa.',
        'violence' => 'Hostigamiento, acoso o malos tratos que se viven en el trabajo.',
        'performance_recognition' => 'Si se reconoce el trabajo y su resultado, y si hay retroalimentación.',
        'belonging_instability' => 'El compromiso con el centro de trabajo y la estabilidad del empleo.',
    ];

    private const int SIDE_SCALE = 80;

    private const int FOCUS_COUNT = 3;

    /** @param  list<int>  $counts */
    public static function total(array $counts): int
    {
        return array_sum($counts);
    }

    /** @param  list<int>  $counts */
    public static function highRisk(array $counts): int
    {
        return array_sum(array_slice($counts, 3));
    }

    /** @param  list<int>  $counts */
    public static function needingAction(array $counts): int
    {
        return array_sum(array_slice($counts, 2));
    }

    public static function shareOf(int $count, int $total): float
    {
        return $total === 0 ? 0.0 : $count / $total * 100;
    }

    /** "45 %", with a non-breaking space so the sign never wraps alone. */
    public static function percentText(int $count, int $total): string
    {
        return (int) round(self::shareOf($count, $total))."\u{A0}%";
    }

    /**
     * Groups from the worst off: by their share in Alto or Muy alto, then in Muy alto, then from Medio up; ties keep their order.
     *
     * @template T of array{levels: list<int>}
     *
     * @param  list<T>  $rows
     * @return list<T>
     */
    public static function rankBySeverity(array $rows): array
    {
        usort($rows, fn (array $a, array $b): int => self::severity($b['levels']) <=> self::severity($a['levels']));

        return $rows;
    }

    /**
     * @param  list<int>  $levels
     * @return list<float>
     */
    private static function severity(array $levels): array
    {
        $total = self::total($levels);

        return [self::shareOf(self::highRisk($levels), $total), self::shareOf($levels[4] ?? 0, $total), self::shareOf(self::needingAction($levels), $total)];
    }

    /** @param  list<int>  $counts */
    public static function riskVerdict(array $counts): string
    {
        $answered = self::total($counts);
        $high = self::highRisk($counts);
        $medium = $counts[2] ?? 0;

        if ($high > 0) {
            return "{$high} de {$answered} cuestionarios (".self::percentText($high, $answered).') quedan en riesgo alto o muy alto.';
        }

        if ($medium > 0) {
            return "Ningún cuestionario queda en riesgo alto o muy alto; {$medium} de {$answered} (".self::percentText($medium, $answered).') quedan en riesgo medio.';
        }

        return "Los {$answered} cuestionarios quedan en riesgo nulo o bajo: la norma no pide un Programa de intervención.";
    }

    /**
     * Where to act first: up to three domains with someone in Alto or Muy alto, the worst first.
     *
     * @template T of array{levels: list<int>}
     *
     * @param  list<T>  $domains
     * @return list<T>
     */
    public static function focusDomains(array $domains): array
    {
        return array_slice(array_values(array_filter(self::rankBySeverity($domains), fn (array $domain): bool => self::highRisk($domain['levels']) > 0)), 0, self::FOCUS_COUNT);
    }

    /**
     * The level most questionnaires fall in; on a tie, the higher one.
     *
     * @param  list<int>  $counts
     */
    public static function mostFrequentLevel(array $counts): int
    {
        $best = 0;

        foreach ($counts as $level => $count) {
            $best = $count >= $counts[$best] ? $level : $best;
        }

        return $best;
    }

    /**
     * One square per questionnaire by its level, then an empty one (null) per person missing.
     *
     * @param  list<int>  $final
     * @return list<int|null>
     */
    public static function waffleCells(array $final, int $missing): array
    {
        $cells = [];

        foreach ($final as $level => $count) {
            array_push($cells, ...array_fill(0, $count, $level));
        }

        return [...$cells, ...array_fill(0, max(0, $missing), null)];
    }

    /** Ten squares per row up to fifty, twenty above. */
    public static function waffleColumns(int $squares): int
    {
        return $squares <= 50 ? 10 : 20;
    }

    /**
     * A group split in Nulo to Medio (low) and in Alto or Muy alto (high), as shares of it: the two sides of the axis.
     *
     * @param  list<int>  $counts
     * @return array{low: float, high: float}
     */
    public static function sideShares(array $counts): array
    {
        $answered = self::total($counts);
        $high = self::highRisk($counts);

        return $answered === 0 ? ['low' => 0.0, 'high' => 0.0] : ['low' => ($answered - $high) * 100 / $answered, 'high' => $high * 100 / $answered];
    }

    /**
     * How far each side of the axis reads: 0 to 80 %, or up to the next ten when a group goes past it.
     *
     * @param  list<array{levels: list<int>}>  $rows
     */
    public static function divergingScale(array $rows): int
    {
        $widest = max([self::SIDE_SCALE, ...array_merge(...array_map(fn (array $row): array => array_values(self::sideShares($row['levels'])), $rows))]);

        return (int) ceil($widest / 10) * 10;
    }

    /**
     * Each category with its domains, both from the worst off.
     *
     * @param  list<array{key: string, label: string, category: string|null, levels: list<int>}>  $categories
     * @param  list<array{key: string, label: string, category: string|null, levels: list<int>}>  $domains
     * @return list<array{category: array{key: string, label: string, category: string|null, levels: list<int>}, domains: list<array{key: string, label: string, category: string|null, levels: list<int>}>}>
     */
    public static function nestDomains(array $categories, array $domains): array
    {
        return array_map(fn (array $category): array => [
            'category' => $category,
            'domains' => self::rankBySeverity(array_values(array_filter($domains, fn (array $domain): bool => $domain['category'] === $category['key']))),
        ], self::rankBySeverity($categories));
    }

    /**
     * An area's final score in three: Nulo or Bajo, Medio, and Alto or Muy alto.
     *
     * @param  list<int>  $final
     * @return list<int>
     */
    public static function areaBuckets(array $final): array
    {
        return [($final[0] ?? 0) + ($final[1] ?? 0), $final[2] ?? 0, self::highRisk($final)];
    }

    /**
     * How many questionnaires belong to the areas not shown: they count in the total, never on their own.
     *
     * @param  array{visible: list<array{answered: int}>, hidden: int}  $areas
     */
    public static function hiddenQuestionnaires(int $answered, array $areas): int
    {
        return $answered - array_sum(array_column($areas['visible'], 'answered'));
    }

    public static function domainDescription(string $key): ?string
    {
        return self::DOMAIN_DESCRIPTIONS[$key] ?? null;
    }

    /** The tone a share in Alto or Muy alto is written in: Muy alto from 60 %, Alto from 45 %, plain below. */
    public static function highTone(int $percent): ?string
    {
        return match (true) {
            $percent >= 60 => 'very_high',
            $percent >= 45 => 'high',
            default => null,
        };
    }

    /** What incise g says when the Programa de intervención is not there: why, in the words of num. 8.3. */
    public static function interventionText(string $state): string
    {
        return match ($state) {
            'not_required' => 'La norma no pide un Programa de intervención: ningún cuestionario quedó en riesgo medio o más (numeral 8.3).',
            'below_minimum' => 'Con tan pocos cuestionarios no se muestran niveles de riesgo, así que no se deriva un Programa de intervención.',
            'missing' => 'Los resultados piden un Programa de intervención y todavía no se ha creado.',
            default => '',
        };
    }

    /** @param  array{levels: list<int>}  $domain */
    public static function strengthCaption(array $domain): string
    {
        return self::highRisk($domain['levels']) > 0 ? 'Dominio con menor riesgo' : 'Fortaleza';
    }

    /**
     * The three things to read first: the worst domain, the area that concentrates the risk, and the strength.
     *
     * @param  array{final: list<int>, domains: list<array{key: string, label: string, category: string|null, levels: list<int>}>}  $results
     * @param  array{visible: list<array{name: string, answered: int, final: list<int>}>}  $areas
     * @return list<array{tone: string, title: string, detail: string}>
     */
    public static function keyFindings(array $results, array $areas): array
    {
        $ranked = self::rankBySeverity($results['domains']);
        $worst = $ranked[0] ?? null;
        $best = $ranked === [] ? null : $ranked[count($ranked) - 1];

        if ($worst === null || $best === null || self::highRisk($worst['levels']) === 0) {
            return [['tone' => 'strength', 'title' => 'Ningún dominio en riesgo alto o muy alto', 'detail' => self::riskVerdict($results['final'])]];
        }

        return array_values(array_filter([
            self::focusFinding($worst),
            self::areaFinding($areas['visible']),
            count($ranked) === 1 ? null : self::strengthFinding($best),
        ]));
    }

    /**
     * A bar of counts as segments from the first level, each as wide as its share of 100; the empty levels are left out.
     *
     * @param  list<int>  $counts
     * @param  int  $from  the level of the first count: 3 for the side in Alto or Muy alto
     * @return list<array{level: int, x: float, width: float}>
     */
    public static function segments(array $counts, int $from = 0): array
    {
        $total = self::total($counts);
        $x = 0.0;
        $segments = [];

        foreach ($counts as $index => $count) {
            if ($count > 0) {
                $width = self::shareOf($count, $total);
                $segments[] = ['level' => $from + $index, 'x' => $x, 'width' => $width];
                $x += $width;
            }
        }

        return $segments;
    }

    /**
     * @param  array{label: string, levels: list<int>}  $domain
     * @return array{tone: string, title: string, detail: string}
     */
    private static function focusFinding(array $domain): array
    {
        $answered = self::total($domain['levels']);
        $high = self::highRisk($domain['levels']);
        $veryHigh = $domain['levels'][4] ?? 0;

        return [
            'tone' => 'risk',
            'title' => "{$domain['label']} es el foco principal",
            'detail' => "{$high} de {$answered} cuestionarios (".self::percentText($high, $answered).') quedan en alto o muy alto'.($veryHigh > 0 ? "; {$veryHigh} de ellos en muy alto" : '').'.',
        ];
    }

    /**
     * @param  list<array{name: string, answered: int, final: list<int>}>  $areas
     * @return array{tone: string, title: string, detail: string}|null
     */
    private static function areaFinding(array $areas): ?array
    {
        if (count($areas) < 2) {
            return null;
        }

        $worst = self::rankBySeverity(array_map(fn (array $area): array => [...$area, 'levels' => $area['final']], $areas))[0];

        return [
            'tone' => 'risk',
            'title' => "{$worst['name']} concentra el riesgo",
            'detail' => self::highRisk($worst['final'])." de {$worst['answered']} cuestionarios del área quedan en alto o muy alto.",
        ];
    }

    /**
     * @param  array{label: string, levels: list<int>}  $domain
     * @return array{tone: string, title: string, detail: string}
     */
    private static function strengthFinding(array $domain): array
    {
        $high = self::highRisk($domain['levels']);

        // A strength has nobody in Alto or Muy alto; with someone there it is only the lowest risk of the lot.
        return $high > 0
            ? ['tone' => 'strength', 'title' => "{$domain['label']} es el dominio con menor riesgo", 'detail' => 'Solo '.self::percentText($high, self::total($domain['levels'])).' en alto o muy alto: es el que menos riesgo concentra.']
            : ['tone' => 'strength', 'title' => "{$domain['label']} es la fortaleza", 'detail' => 'Ningún cuestionario en alto o muy alto. Es la base para construir el programa.'];
    }
}
