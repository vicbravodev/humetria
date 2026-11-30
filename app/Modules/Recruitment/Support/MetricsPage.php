<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use App\Modules\Tenancy\Contracts\WorkCenters;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * The page Métricas (board Métricas): the filters it was asked for, the three KPI with how each is calculated, the
 * conversion by stage, where the hires came from and the time to fill by month, each figure already written. An unknown
 * period is the last 12 months; an unknown center, every center. An empty period has no figures: «Sin datos», never 0.
 */
final readonly class MetricsPage
{
    private const array STAGES = ['applied' => 'Postulados', 'screening' => 'Filtro', 'interview' => 'Entrevista', 'assessment' => 'Evaluación', 'offer' => 'Oferta', 'hired' => 'Contratados']; // @pest-mutate-ignore: RemoveArrayItem

    private const array MONTHS = [1 => 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre']; // @pest-mutate-ignore: DecrementInteger,IncrementInteger,RemoveArrayItem

    public function __construct(private Metrics $metrics, private WorkCenters $centers) {}

    /** @return array<string, mixed> */
    public function show(string $period, string $center, string $area): array
    {
        $periods = $this->periods(CarbonImmutable::now(config()->string('app.display_timezone')));
        [$period, $from, $to, $phrase] = $this->period($period);
        $found = Str::isUuid($center) ? $this->centers->findActive($center) : null;
        $area = $area === '' ? null : $area;
        $metrics = $this->metrics->for(new MetricsFilter($found?->id, $area, $from->utc(), $to->utc()));

        return [
            'filters' => ['center' => $found === null ? null : ['value' => $found->id, 'label' => $found->name], 'area' => $area, 'period' => $period],
            'periods' => array_map(fn (array $one): array => ['value' => $one[0], 'label' => $one[4]], $periods),
            'empty' => $metrics->empty(),
            'summary' => ($metrics->hires === 0 ? 'Sin plazas cubiertas' : self::count($metrics->hires, 'plaza cubierta', 'plazas cubiertas'))." {$phrase}. Cada cifra dice cómo se calcula.",
            'kpis' => $this->kpis($metrics),
            'funnel' => $this->funnel($metrics),
            'sources' => $this->sources($metrics),
            'months' => $this->months($metrics),
        ];
    }

    /**
     * A period of the page by its key, the last 12 months when it is none of them: its key, from and to in the company's
     * clock, and how a sentence says it. None is longer than 12 months, the most the NMX-R-025 evidence may cover.
     *
     * @return array{0: string, 1: CarbonImmutable, 2: CarbonImmutable, 3: string, 4: string}
     */
    public function period(string $key): array
    {
        $periods = $this->periods(CarbonImmutable::now(config()->string('app.display_timezone')));

        // A year is a number: as a key of an array PHP would turn it into an integer, so the periods are a list.
        return array_values(array_filter($periods, fn (array $one): bool => $one[0] === $key))[0] ?? $periods[0];
    }

    /** @return non-empty-list<array{0: string, 1: CarbonImmutable, 2: CarbonImmutable, 3: string, 4: string}> each period: its key, from, to, how a sentence says it, its label */
    private function periods(CarbonImmutable $today): array
    {
        $year = $today->year;
        $previous = $year - 1;
        $quarter = $today->firstOfQuarter();
        $last = $today->lastOfQuarter()->endOfDay();
        $short = fn (CarbonImmutable $day): string => Str::ucfirst(Str::substr(self::MONTHS[$day->month], 0, 3));

        return [
            ['12m', $today->startOfMonth()->subMonths(11), $today->endOfMonth(), 'en los últimos 12 meses', 'Últimos 12 meses'],
            ["{$year}", $today->startOfYear(), $today->endOfYear(), "en {$year}", "{$year}"],
            ["{$previous}", $today->subYear()->startOfYear(), $today->subYear()->endOfYear(), "en {$previous}", "{$previous}"],
            ['quarter', $quarter, $last, 'de '.self::MONTHS[$quarter->month].' a '.self::MONTHS[$last->month]." de {$year}", $short($quarter).' a '.Str::lower($short($last))." {$year}"],
        ];
    }

    /** @return list<array{label: string, value: string, definition: string}> */
    private function kpis(MetricsData $metrics): array
    {
        $inside = match (true) { // @pest-mutate-ignore: TrueToFalse
            $metrics->hires === 0 => '',
            $metrics->internalHires === 0 => ' Ninguna plaza se cubrió con gente de la empresa.',
            $metrics->hires === 1 => ' La plaza se cubrió con gente de la empresa.',
            default => " {$metrics->internalHires} de las {$metrics->hires} plazas ".($metrics->internalHires === 1 ? 'se cubrió' : 'se cubrieron').' con gente de la empresa.',
        };

        return [
            ['label' => 'Tiempo para cubrir', 'value' => self::days($metrics->timeToFillDays), 'definition' => 'Mediana. De la requisición aprobada, o de la vacante abierta por RH, a la oferta aceptada (ISO/TS 30430).'],
            ['label' => 'Tiempo para contratar', 'value' => self::days($metrics->timeToHireDays), 'definition' => 'Mediana. De la postulación a la oferta aceptada.'],
            [
                'label' => 'Ofertas aceptadas',
                'value' => $metrics->offerAcceptanceRate === null ? 'Sin datos' : round($metrics->offerAcceptanceRate).' %',
                'definition' => $metrics->offersAnswered === 0 ? 'Ninguna oferta respondida en el periodo.' : "De las ofertas respondidas en el periodo, las aceptadas: {$metrics->offersAccepted} de {$metrics->offersAnswered}.{$inside}",
            ],
        ];
    }

    /** @return list<array{name: string, percent: int|float, text: string, note: string}> */
    private function funnel(MetricsData $metrics): array
    {
        $first = $metrics->stageConversion['applied'] ?? 0;
        $rows = [];
        $before = null;

        foreach (self::STAGES as $type => $name) {
            $reached = $metrics->stageConversion[$type] ?? 0;
            $previous = $before === null ? 0 : ($metrics->stageConversion[$before] ?? 0);
            $passed = $previous === 0 ? '' : round($reached / $previous * 100).' %';
            $rows[] = [
                'name' => $name,
                'percent' => self::share($reached, $first),
                'text' => number_format($reached),
                'note' => match (true) { // @pest-mutate-ignore: TrueToFalse
                    $passed === '' => '',
                    $before === 'applied' => "{$passed} pasa",
                    default => "{$passed} de ".self::STAGES[$before ?? 'applied'],
                },
            ];
            $before = $type;
        }

        return $rows;
    }

    /** @return list<array{name: string, percent: int|float, text: string}> */
    private function sources(MetricsData $metrics): array
    {
        $top = $metrics->hiresBySource[0]['hires'] ?? 0;

        return array_map(fn (array $source, int $index): array => [
            'name' => $source['name'],
            'percent' => self::share($source['hires'], $top),
            'text' => $index === 0 ? self::count($source['hires'], 'contratado', 'contratados') : number_format($source['hires']),
        ], $metrics->hiresBySource, array_keys($metrics->hiresBySource));
    }

    /** @return list<array{key: string, label: string, valueText: string, tooltip: string, percent: int|float}> */
    private function months(MetricsData $metrics): array
    {
        $top = $metrics->timeToFillByMonth === [] ? 0.0 : max($metrics->timeToFillByMonth);
        $columns = [];

        foreach ($metrics->timeToFillByMonth as $key => $days) {
            [$year, $number] = array_map(intval(...), explode('-', $key));
            $name = self::MONTHS[$number] ?? '';
            $columns[] = [
                'key' => $key,
                'label' => Str::substr($name, 0, 3),
                'valueText' => (string) round($days),
                'tooltip' => Str::ucfirst($name)." de {$year}: ".self::days($days),
                'percent' => $top > 0 ? self::share($days, $top) : 0,
            ];
        }

        return $columns;
    }

    private static function days(?float $days): string
    {
        return $days === null ? 'Sin datos' : self::count((int) round($days), 'día', 'días');
    }

    private static function count(int $count, string $one, string $many): string
    {
        return number_format($count).' '.($count === 1 ? $one : $many);
    }

    /** What part of the largest a figure is, 0 to 100 with one decimal; a whole number stays whole. */
    private static function share(int|float $part, int|float $whole): int|float
    {
        $share = $whole > 0 ? round($part / $whole * 100, 1) : 0.0;

        return floor($share) === $share ? (int) $share : $share;
    }
}
