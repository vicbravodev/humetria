<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Support;

use App\Modules\Surveys\Enums\ApplicationStatus;
use App\Modules\Surveys\Enums\UnavailableReason;
use App\Modules\Surveys\Models\Application;

/**
 * Whether an application takes answers now, by its status and its days: open, until its last day ends in Mexico (the clock
 * closes it a moment later). A scheduled one waits for the clock that opens it; a draft leads nowhere.
 */
final class ApplicationAvailability
{
    /** Why it does not take answers, or null when it does. */
    public static function reason(Application $application): ?UnavailableReason
    {
        return match (true) {
            $application->status === ApplicationStatus::Draft => UnavailableReason::Invalid,
            $application->status === ApplicationStatus::Scheduled => UnavailableReason::NotOpen,
            $application->status === ApplicationStatus::Closed, SurveyClock::hasClosed($application->closes_on) => UnavailableReason::Closed,
            default => null,
        };
    }
}
