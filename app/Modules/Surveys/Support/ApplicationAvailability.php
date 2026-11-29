<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Support;

use App\Modules\Surveys\Enums\ApplicationStatus;
use App\Modules\Surveys\Enums\UnavailableReason;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\Invitation;

/**
 * Whether an application takes answers now, by its status and its days: from 00:00 of its first day in Mexico (a scheduled
 * one too, before the clock that opens it runs) until its last day ends there (the clock closes it a moment later). A draft
 * leads nowhere.
 */
final class ApplicationAvailability
{
    /** Why it does not take answers, or null when it does. */
    public static function reason(Application $application): ?UnavailableReason
    {
        return match (true) { // @pest-mutate-ignore: TrueToFalse
            $application->status === ApplicationStatus::Draft => UnavailableReason::Invalid,
            $application->status === ApplicationStatus::Scheduled && ! SurveyClock::hasOpened($application->opens_on) => UnavailableReason::NotOpen,
            $application->status === ApplicationStatus::Closed, SurveyClock::hasClosed($application->closes_on) => UnavailableReason::Closed,
            default => null,
        };
    }

    /**
     * Why it does not take this person's answer by their invitation, or null when it does. Whoever answered always reads that
     * they did, even once it closed (the link is theirs: it tells no one else anything); a cancelled invitation reads why the
     * application takes none first, as the close cancels whoever had not answered.
     */
    public static function reasonFor(Application $application, Invitation $invitation): ?UnavailableReason
    {
        return match (true) { // @pest-mutate-ignore: TrueToFalse
            $invitation->answered => UnavailableReason::Answered,
            default => self::reason($application) ?? ($invitation->cancelled ? UnavailableReason::Cancelled : null),
        };
    }
}
