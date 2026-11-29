<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Support\Results;

use App\Modules\Surveys\Enums\FindingType;

/**
 * One of «Lo que dicen los datos»: its kind, how much it matters, the question (and matrix row) it speaks of and its figures,
 * which the panel puts into the fixed text of its kind. The figures by kind:
 * - strength, opportunity: favorable, average (the survey's average favorable);
 * - change: from, to, difference;
 * - gap: high, low, difference, highGroup, lowGroup (the groups of the cut, or the values of the sum's field);
 * - distinguishes: promoters, detractors (the favorable share among each), difference.
 */
final readonly class Finding
{
    /**
     * @param  'high'|'medium'|'low'  $impact
     * @param  array<string, int|string>  $numbers
     */
    public function __construct(
        public FindingType $type,
        public string $impact,
        public string $questionKey,
        public ?int $row,
        public array $numbers,
    ) {}
}
