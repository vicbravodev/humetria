<?php

declare(strict_types=1);

namespace App\Modules\Compensation\Support;

use App\Modules\Compensation\Enums\AssumptionKey;
use App\Support\Mxn;
use Carbon\CarbonImmutable;

/**
 * What the printed report of a scenario reads from the report the screen gets (ReportBuilder), in the same words as
 * lib/compensation/report*.ts, save that paper speaks to nobody in particular where the screen tutea: the verdict, the anchors,
 * the cascade, the steps, who receives the raise, the scenarios it is weighed against, the years, the caveats and the notes. It
 * never reads anything else, so a link's report keeps its groups folded and names nobody, as on screen.
 *
 * @phpstan-type Concept array{type: string, key: string, label: string, first_year_cents: int, recurring_cents: int, after_text: string}
 * @phpstan-type Raise array{label: string, group: string, people: int, monthly_raise_cents: int}
 * @phpstan-type Example array{workers: int, monthly_payroll_cents: int, monthly_salary_cents: int, monthly_raise_cents: int, aguinaldo_days: string, vacation_days: string, vacation_premium_percent: string, salary_extra_year_cents: int, bonus_extra_year_cents: int, premium_extra_year_cents: int, factor: string, sbc_before_cents: int, sbc_after_cents: int, contributions_extra_year_cents: int, payroll_tax_extra_year_cents: int, total_extra_year_cents: int, total_extra_month_cents: int}
 * @phpstan-type Scenario array{id: string, name: string, effective_on: string, retroactive_months: int, unionized_raise: string, trusted_raise: string|null, raise_text: string, raise_text_mxn: string, raise_unit: string, source: string, pay_basis: string, average: array{workers: int, monthly_salary_text: string}|null}
 * @phpstan-type Headline array{people: int, retroactive_months: int, first_year_cents: int, recurring_cents: int, retroactive_cents: int}
 * @phpstan-type Impact array{salary_growth_bp: int, payroll_growth_bp: int, drag_hundredths: int, inflation_bp: int, real_raise_bp: int, per_person_month_cents: int}
 * @phpstan-type Warnings array{individual: array{count: int, percent: string, over_tenth: bool}, uncosted: list<array{label: string, people: int}>, uncalculated: list<string>, stale: list<string>, class_one_premium: bool}
 * @phpstan-type Line array{label: string, value: string}
 * @phpstan-type Step array{key: string, title: string, lines: list<Line>, result: Line}
 */
final class ReportPaper
{
    /** The employer lines that are the quotas of the IMSS for a reader: its branches, retirement and cesantía. */
    private const array IMSS_LINES = ['work_risk', 'retirement', 'severance_old_age'];

    private const array MONTHS = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];

    private const array BONUSES = ['benefit:christmas_bonus', 'benefit:vacation_premium'];

    private const array NOTES = [
        'salary' => 'El aumento mismo.',
        'bonuses' => 'Suben porque se pagan sobre el salario diario.',
        'imss' => 'Suben con el nuevo SBC; la cuota fija no.',
        'contribution:infonavit' => 'Se calcula sobre el nuevo SBC.',
        'contribution:payroll_tax' => 'Se calcula sobre la nómina gravable.',
    ];

    /** What a raise has to be weighed against besides its cost: guidance to decide with, no figure of ours. */
    public const array EVALUATION_POINTS = [
        ['Compresión salarial', 'Un mismo porcentaje separa más a quien gana más y un monto fijo acerca a las categorías. Conviene ver cuánto queda entre un nivel y el siguiente después del aumento.'],
        ['Competitividad de mercado', 'Los salarios nuevos se comparan con lo que paga el sector y la región de la empresa por los mismos puestos. Un aumento puede ser alto en costo y aun así quedar debajo del mercado.'],
        ['Horas extra y días festivos', 'Este reporte no calcula horas extra ni días festivos: si el salario sube, también sube lo que se paga por cada hora y cada día trabajado en descanso.'],
        ['Prestaciones superiores a la ley', 'Vales, bonos y fondo de ahorro suman al costo si el contrato los liga al salario. Conviene revisar cuáles se pagan sobre el sueldo y cuáles son un monto fijo.'],
        ['Capacidad financiera', 'El costo del primer año y el de los siguientes se ponen frente al flujo y los márgenes de la empresa, para decidir si se absorbe, se traslada o se escalona.'],
        ['Productividad', 'Un aumento puede ir de la mano de metas de asistencia, calidad o rotación. Conviene definirlas antes de negociar, no después.'],
    ];

    /** What the platform's sources of the assumptions say to the reader («tú» on screen), as paper says it. */
    private const array NEUTRAL_SOURCES = [
        'Captura la de tu empresa.' => 'Conviene capturar la de la empresa.',
        'captura el de tu empresa.' => 'conviene capturar el de la empresa.',
        'Si lo capturas,' => 'Si se captura,',
    ];

    /** What this report does not calculate, always said. */
    private const array ALWAYS = [
        ['Tasas y valores del año.', 'Las cuotas, la UMA y el salario mínimo son los vigentes en la fecha en que entra el aumento, y rigen los doce meses del cálculo.'],
        ['Redondeo.', 'Cada monto se calcula al centavo por persona y por mes, y el SBC se trunca al centavo (criterio de cálculo de Humetría): la suma de las partes es el total.'],
        ['Lo que no se calcula.', 'Horas extra, bonos variables, nuevas contrataciones del año y prestaciones fuera del escenario. Tampoco sustituye una valuación actuarial (NIF D-3) ni es asesoría legal o fiscal.'],
    ];

    public static function countOf(int $count, string $one, string $many): string
    {
        return $count.' '.($count === 1 ? $one : $many);
    }

    /** "5.82" for 582 basis points, "6" for 600: the decimals it has, two at most. */
    public static function bpText(int $basisPoints): string
    {
        return self::trimmed(number_format($basisPoints / 100, 2));
    }

    /** "74.6 %": a share with one decimal at most. */
    public static function percentText(int $part, int $whole): string
    {
        return self::trimmed(number_format($whole === 0 ? 0 : $part / $whole * 100, 1)).' %';
    }

    /** "sin retroactivo", "1 mes de retroactivo", "2 meses de retroactivo". */
    public static function retroText(int $months): string
    {
        return $months === 0 ? 'sin retroactivo' : self::countOf($months, 'mes', 'meses').' de retroactivo';
    }

    /** The share of the largest, 0 to 100 with one decimal: the width of a bar. */
    public static function percentOf(float $value, float $max): float
    {
        return $max <= 0 || $value <= 0 ? 0.0 : min(100.0, round($value / $max * 1000) / 10);
    }

    /** "+5.82 %", "-1.20 %", "0.00 %": a figure of the summary in hundredths of a percent. */
    public static function signedPercent(int $hundredths): string
    {
        return ($hundredths > 0 ? '+' : '').number_format($hundredths / 100, 2).' %';
    }

    /**
     * The answer in a sentence: what it costs, how much the payroll really grows, and what it does against inflation.
     *
     * @param  array{headline: Headline, impact: Impact}  $report
     * @return list<string>
     */
    public static function verdict(array $report, bool $union): array
    {
        $headline = $report['headline'];
        $impact = $report['impact'];

        if ($headline['people'] === 0) {
            return ['Aún no hay personas costeadas: faltan los datos del padrón.'];
        }

        $real = $impact['real_raise_bp'];

        return [
            'Este aumento cuesta '.Mxn::withCode($headline['first_year_cents']).' el primer año a '.self::people($headline['people'], $union).'. Con prestaciones y cuotas, la nómina sube '.self::bpText($impact['payroll_growth_bp']).' %, frente al '.self::bpText($impact['salary_growth_bp']).' % del salario.',
            'Frente a una inflación de '.self::bpText($impact['inflation_bp']).' %, el salario '.($real < 0 ? 'pierde' : 'gana').' '.self::bpText(abs($real)).' % de poder de compra.',
        ];
    }

    /**
     * The four anchors the report opens with: what it costs, what the payroll really grows, a person a month, and each peso dragged.
     *
     * @param  array{headline: Headline, impact: Impact}  $report
     * @return list<array{caption: string, value: string, note: string}>
     */
    public static function figures(array $report, bool $union): array
    {
        $headline = $report['headline'];
        $impact = $report['impact'];
        $months = $headline['retroactive_months'];
        $salary = self::bpText($impact['salary_growth_bp']).' %';

        return [
            ['caption' => 'Cuesta el primer año', 'value' => Mxn::withCode($headline['first_year_cents']),
                'note' => $months > 0 ? 'Incluye '.Mxn::withCode($headline['retroactive_cents']).' de '.self::retroText($months) : Mxn::withCode($headline['recurring_cents']).' al año sin retroactivo'],
            ['caption' => 'Sube la nómina', 'value' => self::signedPercent($impact['payroll_growth_bp']),
                'note' => $impact['payroll_growth_bp'] < $impact['salary_growth_bp'] ? "El salario sube {$salary}; la cuota fija del IMSS no sube con él" : "El salario sube {$salary}; las cuotas y prestaciones suben con él"],
            ['caption' => 'Por persona al mes', 'value' => Mxn::withCode($impact['per_person_month_cents']),
                'note' => 'Costo extra para la empresa, '.self::people($headline['people'], $union)],
            ['caption' => 'Cada '.Mxn::withCode(100).' de aumento cuesta', 'value' => Mxn::withCode($impact['drag_hundredths']),
                'note' => 'Ya con aguinaldo, prima, IMSS e Infonavit'],
        ];
    }

    /**
     * What each concept adds to the first year as the cascade draws it: the quotas of the IMSS together, from the salary down.
     *
     * @param  list<Concept>  $concepts
     * @return list<array{key: string, label: string, cents: int}>
     */
    public static function costSteps(array $concepts): array
    {
        $steps = [];

        foreach ($concepts as $concept) {
            $imss = $concept['type'] === 'contribution' && (str_starts_with($concept['key'], 'imss_') || in_array($concept['key'], self::IMSS_LINES, true));
            $key = $concept['type'] === 'salary' ? 'salary' : ($imss ? 'imss' : "{$concept['type']}:{$concept['key']}");
            $steps[$key] = ['key' => $key, 'label' => $imss ? 'Cuotas del IMSS' : $concept['label'], 'cents' => ($steps[$key]['cents'] ?? 0) + $concept['first_year_cents']];
        }

        return self::bySize(array_values(array_filter($steps, fn (array $step): bool => $step['cents'] !== 0)));
    }

    /**
     * «De dónde sale el costo»: each concept stacked to the first year, as fractions of the plot from its start, and the total.
     *
     * @param  array{concepts: list<Concept>, headline: Headline}  $report
     * @return list<array{label: string, value: string, from: float, to: float, total: bool}>
     */
    public static function waterfall(array $report): array
    {
        $steps = self::costSteps($report['concepts']);
        $points = [0];

        foreach ($steps as $step) {
            $points[] = $points[count($points) - 1] + $step['cents'];
        }

        $low = min($points);
        $span = max($points) - $low;
        $at = fn (int $point): float => $span === 0 ? 0.0 : ($point - $low) / $span;
        $bars = [];

        foreach ($steps as $index => $step) {
            $bars[] = ['label' => $step['label'], 'value' => Mxn::withCode($step['cents']), 'from' => $at(min($points[$index], $points[$index + 1])), 'to' => $at(max($points[$index], $points[$index + 1])), 'total' => false];
        }

        $last = $points[count($points) - 1];

        return [...$bars, ['label' => 'Primer año', 'value' => Mxn::withCode($report['headline']['first_year_cents']), 'from' => $at(min(0, $last)), 'to' => $at(max(0, $last)), 'total' => true]];
    }

    /**
     * «Qué sube y por qué»: each source of the cost with its share of the first year and the reason it moves.
     *
     * @param  array{concepts: list<Concept>, headline: Headline}  $report
     * @return list<array{label: string, value: string, share: string, percent: float, note: string}>
     */
    public static function costGroups(array $report): array
    {
        $total = $report['headline']['first_year_cents'];
        $steps = self::costSteps($report['concepts']);
        $bonuses = array_values(array_filter($steps, fn (array $step): bool => in_array($step['key'], self::BONUSES, true)));
        $rest = array_values(array_filter($steps, fn (array $step): bool => ! in_array($step['key'], self::BONUSES, true)));
        $merged = $bonuses === [] ? $rest : self::bySize([...$rest, ['key' => 'bonuses', 'label' => 'Aguinaldo y prima vacacional', 'cents' => array_sum(array_column($bonuses, 'cents'))]]);

        return array_map(fn (array $step): array => [
            'label' => $step['label'],
            'value' => Mxn::withCode($step['cents']),
            'share' => self::percentText($step['cents'], $total),
            'percent' => self::percentOf($step['cents'], $total),
            'note' => self::NOTES[$step['key']] ?? 'Prestación del contrato que sube con el salario.',
        ], $merged);
    }

    /**
     * What does not move with the raise: the fixed quota of the IMSS, with what it costs a year; nothing when every line moves.
     *
     * @param  list<Concept>  $concepts
     */
    public static function unchangedNote(array $concepts): ?string
    {
        $fixed = array_find($concepts, fn (array $concept): bool => $concept['key'] === 'imss_fixed' && $concept['first_year_cents'] === 0 && $concept['after_text'] !== '$0.00');

        return $fixed === null ? null : "No sube con el aumento: la cuota fija del IMSS, {$fixed['after_text']}\u{A0}MXN al año, porque se calcula con la UMA y no con el salario.";
    }

    /**
     * «El cálculo paso a paso»: from the raise to the cost of the first year, each step with what it takes and what it gives.
     *
     * @param  array{scenario: Scenario, headline: Headline, impact: Impact, concepts: list<Concept>, example: Example|null}  $report
     * @return list<Step>
     */
    public static function steps(array $report): array
    {
        return $report['example'] === null ? self::rosterSteps($report) : self::exampleSteps($report, $report['example']);
    }

    /**
     * «Ejemplo base»: what the walk starts from; none for the roster.
     *
     * @param  array{scenario: Scenario, example: Example|null}  $report
     * @return list<Line>|null
     */
    public static function baseFacts(array $report): ?array
    {
        $example = $report['example'];

        return $example === null ? null : [
            ['label' => 'Trabajadores', 'value' => (string) $example['workers']],
            ['label' => 'Nómina mensual', 'value' => Mxn::withCode($example['monthly_payroll_cents'])],
            ['label' => 'Salario promedio', 'value' => Mxn::withCode($example['monthly_salary_cents'])],
            ['label' => 'Aumento propuesto', 'value' => $report['scenario']['raise_text_mxn']],
            ['label' => 'Aguinaldo', 'value' => "{$example['aguinaldo_days']} días"],
            ['label' => 'Vacaciones', 'value' => "{$example['vacation_days']} días"],
            ['label' => 'Prima vacacional', 'value' => "{$example['vacation_premium_percent']} %"],
        ];
    }

    /**
     * «Quién recibe el aumento»: pesos a month by category, sindicalizados and confianza on one scale of hundreds of pesos.
     *
     * @param  array{scenario: Scenario, raises: list<Raise>}  $report
     * @return array{groups: list<array{title: string, people: string, rows: list<array{label: string, people: string, value: string, percent: float}>}>, scale: string}
     */
    public static function raiseGroups(array $report, bool $union): array
    {
        $scenario = $report['scenario'];
        $amount = $scenario['raise_unit'] === 'amount';
        $scale = max(100, (int) ceil(max([0, ...array_column($report['raises'], 'monthly_raise_cents')]) / 100 / 100) * 100);
        $groups = [];

        foreach ([['unionized', 'Sindicalizados', $scenario['unionized_raise']], ['trusted', 'Confianza', $scenario['trusted_raise'] ?? $scenario['unionized_raise']]] as [$key, $name, $raise]) {
            $raises = array_values(array_filter($report['raises'], fn (array $row): bool => $row['group'] === $key));

            if ($raises !== []) {
                $groups[] = [
                    'title' => "{$name} · ".($amount ? Mxn::withCode(self::cents($raise)).' al mes' : "{$raise} %"),
                    'people' => self::people(array_sum(array_column($raises, 'people')), $union),
                    'rows' => array_map(fn (array $row): array => ['label' => $row['label'], 'people' => self::people($row['people'], $union), 'value' => '+'.Mxn::withCode($row['monthly_raise_cents']), 'percent' => self::percentOf($row['monthly_raise_cents'] / 100, $scale)], $raises),
                ];
            }
        }

        return ['groups' => $groups, 'scale' => 'Escala común de '.Mxn::withCode(0).' a '.Mxn::withCode($scale * 100).' al mes. Sueldo mensual = salario diario × '.($scenario['pay_basis'] === 'monthly' ? '30' : '30.4').'.'];
    }

    /**
     * «Un monto fijo reparte distinto»: the fixed amount a month that pays the sindicalizados the same in salary as the percent, and
     * what the lowest paid category would receive more with it; nothing for a fixed amount, one category or an even raise.
     *
     * @param  array{scenario: Scenario, raises: list<Raise>}  $report
     */
    public static function fixedAlternative(array $report): ?string
    {
        $unionized = array_values(array_filter($report['raises'], fn (array $row): bool => $row['group'] === 'unionized'));
        $people = array_sum(array_column($unionized, 'people'));
        usort($unionized, fn (array $a, array $b): int => $a['monthly_raise_cents'] <=> $b['monthly_raise_cents']);
        $lowest = $unionized[0] ?? null;
        $even = $people === 0 ? null : (int) round(array_sum(array_map(fn (array $row): int => $row['monthly_raise_cents'] * $row['people'], $unionized)) / $people / 100);

        if ($report['scenario']['raise_unit'] === 'amount' || count($unionized) < 2 || $even === null || $lowest === null || $even * 100 <= $lowest['monthly_raise_cents']) {
            return null;
        }

        return 'Con el mismo costo en salario, '.Mxn::withCode($even * 100).' al mes para cada sindicalizado daría más a quien gana menos: '
            .$lowest['label'].' recibiría '.Mxn::withCode($even * 100 - $lowest['monthly_raise_cents'])." más que con el {$report['scenario']['unionized_raise']} %.";
    }

    /**
     * «El mismo aumento a otros niveles» and «Otras propuestas»: each with its cost, the growth of the payroll, a person a month
     * and its bar against the dearest.
     *
     * @param  list<array{name: string, raise: string, cents: int, growth_bp: int, per_person_cents: int, current: bool}>  $rows
     * @return list<array{name: string, raise: string, cost: string, percent: float, growth: string, perPerson: string, current: bool}>
     */
    public static function scenarioRows(array $rows): array
    {
        $dearest = max([0, ...array_column($rows, 'cents')]);

        return array_map(fn (array $row): array => [
            'name' => $row['name'], 'raise' => $row['raise'], 'cost' => Mxn::text($row['cents']), 'percent' => self::percentOf($row['cents'], $dearest),
            'growth' => '+'.self::bpText($row['growth_bp']).' %', 'perPerson' => Mxn::text($row['per_person_cents']), 'current' => $row['current'],
        ], $rows);
    }

    /**
     * «Los próximos años»: what the proposal adds each year against the dearest year, and all of them together.
     *
     * @param  list<array{effective_on: string, cost_cents: int}>  $projection
     * @return array{columns: list<array{label: string, value: string, percent: float}>, total: string}
     */
    public static function years(array $projection): array
    {
        $dearest = max([0, ...array_column($projection, 'cost_cents')]);

        return [
            'columns' => array_map(fn (array $year): array => ['label' => substr($year['effective_on'], 0, 4), 'value' => Mxn::text($year['cost_cents']), 'percent' => self::percentOf($year['cost_cents'], $dearest)], $projection),
            'total' => Mxn::withCode(array_sum(array_column($projection, 'cost_cents'))),
        ];
    }

    /**
     * «Supuestos y salvedades»: the data that is missing, the premium of class I, the values not yet published and what is never
     * calculated; `open` says whether it can move the number.
     *
     * @param  array{scenario: Scenario, coverage: array{total: int, costed: int}, warnings: Warnings}  $report
     * @return list<array{title: string, detail: string, open: bool}>
     */
    public static function caveats(array $report): array
    {
        $accuracy = self::accuracy($report);
        $stale = $report['warnings']['stale'];

        return [
            ...($accuracy === null ? [] : [['title' => $accuracy['title'], 'detail' => $accuracy['detail'], 'open' => true]]),
            ...($report['warnings']['class_one_premium'] ? [['title' => 'Riesgo de trabajo con la prima media de clase I.', 'detail' => 'La empresa aún no captura la suya: la real puede ser mayor y subir el costo.', 'open' => true]] : []),
            ...($stale === [] ? [] : [['title' => 'Valores fiscales sin publicar.', 'detail' => 'Aún no se publican '.self::listed($stale).'; se usa el último que se conoce.', 'open' => false]]),
            ...array_map(fn (array $caveat): array => ['title' => $caveat[0], 'detail' => $caveat[1], 'open' => false], self::ALWAYS),
        ];
    }

    /**
     * The one notice of accuracy of the report (C6): how many data keep the number from being exact, and which.
     *
     * @param  array{scenario: Scenario, coverage: array{total: int, costed: int}, warnings: Warnings}  $report
     * @return array{missing: int, title: string, detail: string}|null
     */
    public static function accuracy(array $report): ?array
    {
        $left = $report['coverage']['total'] - $report['coverage']['costed'];
        $uncosted = count($report['warnings']['uncosted']);
        $uncalculated = $report['warnings']['uncalculated'];
        $average = $report['scenario']['source'] === 'average';
        $items = [
            ...($left > 0 ? [self::countOf($left, 'persona sin datos completos en el padrón', 'personas sin datos completos en el padrón')] : []),
            ...($uncosted > 0 ? [self::countOf($uncosted, 'categoría sin salario en el tabulador', 'categorías sin salario en el tabulador')] : []),
            ...array_map(fn (string $line): string => match ($line) {
                'IMSS: riesgo de trabajo' => 'la prima de riesgo de trabajo de la empresa',
                'Impuesto sobre nómina' => 'el estado '.($average ? 'donde trabajan' : 'de las personas').', para el impuesto sobre nómina',
                default => mb_strtolower(mb_substr($line, 0, 1)).mb_substr($line, 1),
            }, $uncalculated),
        ];
        $missing = $left + $uncosted + count($uncalculated);

        return $missing === 0 ? null : [
            'missing' => $missing,
            'title' => ($missing === 1 ? 'Falta' : 'Faltan').' '.self::countOf($missing, 'dato', 'datos').' para que el número sea exacto:',
            'detail' => self::listed($items).'.',
        ];
    }

    /**
     * What goes under the annex: who is costed, the fiscal values not yet published and the individual salaries.
     *
     * @param  array{coverage: array{total: int, costed: int}, warnings: Warnings}  $report
     */
    public static function annexNote(array $report): string
    {
        $individual = $report['warnings']['individual'];
        $parts = ["{$report['coverage']['costed']} de ".self::countOf($report['coverage']['total'], 'persona costeada', 'personas costeadas').'.'];

        if ($report['warnings']['stale'] !== []) {
            $parts[] = 'Aún no se publican algunos valores fiscales ('.implode(', ', $report['warnings']['stale']).'); se usa el último que se conoce.';
        }

        if ($individual['count'] > 0) {
            $parts[] = self::countOf($individual['count'], 'persona tiene', 'personas tienen')." sueldo individual ({$individual['percent']} % de la plantilla costeada).";
        }

        if ($individual['count'] > 0 && $individual['over_tenth']) {
            $parts[] = 'Son más de la décima parte: es probable que el tabulador no describa la realidad.';
        }

        return implode(' ', $parts);
    }

    /**
     * Why people are left out: "1 sin categoría y nivel · 2 sin fecha de ingreso".
     *
     * @param  array{without_grade: int, without_hire_date: int, without_group: int}  $causes
     */
    public static function gapCauses(array $causes): string
    {
        return implode(' · ', array_filter([
            $causes['without_grade'] > 0 ? "{$causes['without_grade']} sin categoría y nivel" : null,
            $causes['without_hire_date'] > 0 ? "{$causes['without_hire_date']} sin fecha de ingreso" : null,
            $causes['without_group'] > 0 ? "{$causes['without_group']} sin grupo (sindicalizado o de confianza)" : null,
        ]));
    }

    /**
     * "Autopartes Demo · desde el 1 de enero de 2027 · 5 % sindicalizados · 3 % confianza · 2 meses de retroactivo".
     *
     * @param  array{scenario: Scenario}  $report
     */
    public static function subtitle(array $report, ?string $company): string
    {
        $scenario = $report['scenario'];
        $average = $scenario['average'];
        $since = self::longDate($scenario['effective_on']);

        return implode(' · ', array_filter([
            $company,
            $average === null ? null : 'plantilla promedio de '.self::countOf($average['workers'], 'persona', 'personas')." a {$average['monthly_salary_text']}\u{A0}MXN al mes",
            $since === null ? null : "desde el {$since}",
            $scenario['raise_text_mxn'],
            self::retroText($scenario['retroactive_months']),
        ], fn (?string $part): bool => $part !== null));
    }

    /**
     * The numbered titles of the parts after the summary: who receives the raise only for the roster, the part that weighs it
     * against others only with something to weigh.
     *
     * @return array<string, string>
     */
    public static function titles(bool $quien, bool $ladder, bool $others): array
    {
        $front = match (true) {
            $ladder && $others => 'Frente a otros niveles y otras propuestas',
            $ladder => 'Frente a otros niveles de aumento',
            $others => 'Frente a otras propuestas',
            default => null,
        };
        $parts = array_filter([
            'costo' => 'De dónde sale el costo', 'calculo' => 'El cálculo paso a paso', 'quien' => $quien ? 'Quién recibe el aumento' : null,
            'frente' => $front, 'anios' => 'Los próximos años', 'evaluar' => 'Qué más evaluar', 'supuestos' => 'Supuestos y salvedades', 'anexo' => 'Anexo: detalle por concepto',
        ], fn (?string $title): bool => $title !== null);
        $number = 0;

        return array_map(function (string $title) use (&$number): string {
            $number++;

            return "{$number}. {$title}";
        }, $parts);
    }

    /**
     * What the notice of a shared report says: who shared it, when it ends, and how the privacy of the people is kept.
     *
     * @param  array{scenario: Scenario}  $report
     */
    public static function sharedNotice(array $report, string $company, string $expiresAt, int $minimum): string
    {
        $head = "{$company} compartió este reporte. Vence el {$expiresAt} (hora de la Ciudad de México).";
        $average = $report['scenario']['average'];

        if ($average !== null) {
            return "{$head} Es una estimación sobre una plantilla promedio de ".self::countOf($average['workers'], 'persona', 'personas').' y no incluye datos de ninguna persona.';
        }

        return $minimum <= 1 ? $head : "{$head} Por privacidad, los grupos con menos de {$minimum} personas se muestran juntos como «Otros».";
    }

    /** Where an assumption comes from: the platform's own source without «tú»; what the company wrote, as it wrote it. */
    public static function assumptionSource(string $source): string
    {
        $platform = in_array($source, array_map(fn (AssumptionKey $key): string => $key->defaultSource(), AssumptionKey::cases()), true);

        return $platform ? strtr($source, self::NEUTRAL_SOURCES) : $source;
    }

    /** "1 de enero de 2027", or nothing when the text is not a calendar date. */
    public static function longDate(string $date): ?string
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            return null;
        }

        $day = CarbonImmutable::parse($date);

        return "{$day->day} de ".self::MONTHS[$day->month - 1]." de {$day->year}";
    }

    /**
     * @param  array{scenario: Scenario, headline: Headline, impact: Impact, concepts: list<Concept>}  $report
     * @return list<Step>
     */
    private static function rosterSteps(array $report): array
    {
        $sum = fn (string $type): int => array_sum(array_column(array_filter($report['concepts'], fn (array $concept): bool => $concept['type'] === $type), 'recurring_cents'));
        [$salary, $benefits, $quotas] = [$sum('salary'), $sum('benefit'), $sum('contribution')];

        return [
            ['key' => 'raise', 'title' => 'Aumento salarial', 'lines' => [['label' => 'Aumento', 'value' => $report['scenario']['raise_text_mxn']]], 'result' => ['label' => 'Salario de la plantilla', 'value' => self::perYear($salary)]],
            ['key' => 'benefits', 'title' => 'Prestaciones vinculadas', 'lines' => [['label' => 'Aguinaldo, prima vacacional y las que dependen del salario', 'value' => self::perYear($benefits)]], 'result' => ['label' => 'Prestaciones', 'value' => self::perYear($benefits)]],
            ['key' => 'quotas', 'title' => 'Cuotas patronales adicionales', 'lines' => [['label' => 'IMSS, retiro, cesantía, Infonavit e impuesto sobre nómina', 'value' => self::perYear($quotas)]], 'result' => ['label' => 'Cuotas adicionales', 'value' => self::perYear($quotas)]],
            ['key' => 'integral', 'title' => 'Costo integral', 'lines' => [['label' => 'Salario', 'value' => self::perYear($salary)], ['label' => 'Prestaciones', 'value' => self::perYear($benefits)], ['label' => 'Cuotas', 'value' => self::perYear($quotas)]],
                'result' => ['label' => 'Por persona', 'value' => Mxn::withCode($report['impact']['per_person_month_cents']).' al mes ('.self::countOf($report['headline']['people'], 'persona', 'personas').')']],
            self::totalStep($report['headline']),
        ];
    }

    /**
     * @param  array{scenario: Scenario, headline: Headline}  $report
     * @param  Example  $example
     * @return list<Step>
     */
    private static function exampleSteps(array $report, array $example): array
    {
        $monthly = $example['monthly_salary_cents'];
        $benefits = $example['bonus_extra_year_cents'] + $example['premium_extra_year_cents'];
        $tax = $example['payroll_tax_extra_year_cents'] === 0 ? [] : [['label' => 'Impuesto sobre nómina del estado', 'value' => self::perYear($example['payroll_tax_extra_year_cents'])]];

        return [
            ['key' => 'raise', 'title' => 'Aumento salarial', 'lines' => [['label' => 'Salario mensual', 'value' => Mxn::withCode($monthly)], ['label' => 'Aumento', 'value' => $report['scenario']['raise_text_mxn']]],
                'result' => ['label' => 'Nuevo salario mensual', 'value' => Mxn::withCode($monthly + $example['monthly_raise_cents']).' (+'.Mxn::withCode($example['monthly_raise_cents']).')']],
            ['key' => 'benefits', 'title' => 'Prestaciones vinculadas', 'lines' => [
                ['label' => "Aguinaldo, {$example['aguinaldo_days']} días", 'value' => self::perYear($example['bonus_extra_year_cents'])],
                ['label' => "Prima vacacional, {$example['vacation_days']} días al {$example['vacation_premium_percent']} %", 'value' => self::perYear($example['premium_extra_year_cents'])],
            ], 'result' => ['label' => 'Prestaciones', 'value' => self::perYear($benefits)]],
            ['key' => 'sbc', 'title' => 'Nuevo SBC y factor de integración', 'lines' => [['label' => 'Factor de integración', 'value' => $example['factor']], ['label' => 'SBC diario antes', 'value' => Mxn::withCode($example['sbc_before_cents'])]],
                'result' => ['label' => 'SBC diario nuevo', 'value' => Mxn::withCode($example['sbc_after_cents']).' (+'.Mxn::withCode($example['sbc_after_cents'] - $example['sbc_before_cents']).')']],
            ['key' => 'quotas', 'title' => 'Cuotas patronales adicionales', 'lines' => [['label' => 'IMSS, retiro, cesantía e Infonavit', 'value' => self::perYear($example['contributions_extra_year_cents'])], ...$tax],
                'result' => ['label' => 'Cuotas del SBC, sin impuesto sobre nómina', 'value' => '+'.Mxn::withCode((int) round($example['contributions_extra_year_cents'] / 12)).' al mes']],
            ['key' => 'integral', 'title' => 'Costo integral por persona', 'lines' => [['label' => 'Salario', 'value' => self::perYear($example['salary_extra_year_cents'])], ['label' => 'Prestaciones', 'value' => self::perYear($benefits)], ['label' => 'Cuotas', 'value' => self::perYear($example['contributions_extra_year_cents'])], ...$tax],
                'result' => ['label' => 'Por persona', 'value' => self::perYear($example['total_extra_year_cents']).' ('.Mxn::withCode($example['total_extra_month_cents']).' al mes)']],
            self::totalStep($report['headline']),
        ];
    }

    /**
     * @param  Headline  $headline
     * @return Step
     */
    private static function totalStep(array $headline): array
    {
        $months = $headline['retroactive_months'];

        return ['key' => 'total', 'title' => 'Total de la plantilla', 'lines' => [
            ['label' => 'Personas', 'value' => (string) $headline['people']],
            ['label' => 'Costo integral al año', 'value' => Mxn::withCode($headline['recurring_cents'])],
            ...($months > 0 ? [['label' => 'Retroactivo de '.self::countOf($months, 'mes', 'meses'), 'value' => Mxn::withCode($headline['retroactive_cents'])]] : []),
        ], 'result' => ['label' => 'Costo del primer año', 'value' => Mxn::withCode($headline['first_year_cents'])]];
    }

    private static function perYear(int $cents): string
    {
        return '+'.Mxn::withCode($cents).' al año';
    }

    private static function people(int $people, bool $union): string
    {
        return $union ? self::countOf($people, 'agremiado', 'agremiados') : self::countOf($people, 'persona', 'personas');
    }

    /**
     * From the salary, then the largest.
     *
     * @param  list<array{key: string, label: string, cents: int}>  $steps
     * @return list<array{key: string, label: string, cents: int}>
     */
    private static function bySize(array $steps): array
    {
        usort($steps, fn (array $a, array $b): int => [(int) ($b['key'] === 'salary'), $b['cents']] <=> [(int) ($a['key'] === 'salary'), $a['cents']]);

        return $steps;
    }

    /**
     * "a, b y c".
     *
     * @param  list<string>  $items
     */
    private static function listed(array $items): string
    {
        $last = array_pop($items) ?? '';

        return $items === [] ? $last : implode(', ', $items)." y {$last}";
    }

    /** The cents of an amount as the editor types it ("608.5"), read digit by digit; 0 when it is not one. */
    private static function cents(string $typed): int
    {
        return preg_match('/^(-?)(\d+)(?:\.(\d{1,2}))?$/', trim($typed), $match) === 1
            ? ($match[1] === '-' ? -1 : 1) * ((int) $match[2] * 100 + (int) str_pad($match[3] ?? '', 2, '0'))
            : 0;
    }

    private static function trimmed(string $number): string
    {
        return str_contains($number, '.') ? rtrim(rtrim($number, '0'), '.') : $number;
    }
}
