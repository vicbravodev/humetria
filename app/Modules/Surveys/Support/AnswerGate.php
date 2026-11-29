<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Support;

use App\Modules\Surveys\Enums\EntryChannel;
use App\Modules\Surveys\Enums\UnavailableReason;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\Invitation;

/**
 * The one order in which an application refuses an answer, asked both when a link is opened and when it is sent, so the two
 * never disagree: the company may not use the module, the link is not of the application's entry (a person of the roster
 * only by roster), and then the application and the person's invitation (ApplicationAvailability).
 */
final readonly class AnswerGate
{
    public function __construct(private SendingStop $sendingStop) {}

    /** Why it takes no answer from whoever holds `$invitation` (null: an open link), or null when it takes one. */
    public function reason(Application $application, ?Invitation $invitation): ?UnavailableReason
    {
        return match (true) { // @pest-mutate-ignore: TrueToFalse
            $this->sendingStop->reason() !== null => UnavailableReason::Suspended,
            ($invitation !== null) !== ($application->entry === EntryChannel::Roster) => UnavailableReason::Invalid,
            $invitation === null => ApplicationAvailability::reason($application),
            default => ApplicationAvailability::reasonFor($application, $invitation),
        };
    }
}
