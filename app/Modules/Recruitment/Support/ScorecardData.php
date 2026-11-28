<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use App\Modules\Recruitment\Enums\Recommendation;

/** What an interviewer scored: 1 to 4 by question of the kit (by its id), their overall call and their notes for RH. */
final readonly class ScorecardData
{
    /**
     * @param  array<string, int>  $scores
     */
    public function __construct(
        public array $scores,
        public Recommendation $recommendation,
        public ?string $notes,
    ) {}
}
