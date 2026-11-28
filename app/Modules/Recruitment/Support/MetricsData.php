<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

/**
 * The hiring metrics of a period (design §6.8). A median or a rate without anything to measure is null, never 0: an empty
 * period has no numbers.
 */
final readonly class MetricsData
{
    /**
     * @param  array<string, int>  $stageConversion  how many applications reached each stage type, or went past it
     * @param  list<array{name: string, hires: int}>  $hiresBySource
     * @param  array<string, float>  $timeToFillByMonth  the median of the offers accepted each month (Y-m, in Mexico City)
     */
    public function __construct(
        public ?float $timeToFillDays,
        public ?float $timeToHireDays,
        public array $stageConversion,
        public array $hiresBySource,
        public int $offersSent,
        public int $offersAccepted,
        public ?float $offerAcceptanceRate,
        public int $hires,
        public int $internalHires,
        public ?float $internalFillRate,
        public array $timeToFillByMonth,
    ) {}

    /** Nothing happened in the period: not one application, move, offer nor hire. */
    public function empty(): bool
    {
        return array_sum($this->stageConversion) === 0 && $this->offersSent === 0 && $this->offersAccepted === 0;
    }
}
