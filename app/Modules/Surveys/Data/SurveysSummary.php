<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Data;

use Carbon\CarbonImmutable;

/**
 * The surveys a person may see, as counts: the applications open, the day the next one of them closes (null when none has a
 * closing day), how many were `invited` to them (0 when an open link is among them: there is no whole to count against) and
 * how many `answered`; and whether the last one that closed reached the minimum of answers to show its results (null when
 * none has closed).
 */
final readonly class SurveysSummary
{
    public function __construct(
        public int $openApplications,
        public ?CarbonImmutable $nextClosesOn,
        public int $invited,
        public int $answered,
        public ?bool $lastClosedReachedMinimum,
    ) {}
}
