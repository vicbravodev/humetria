<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Listeners;

use App\Modules\Notifications\Enums\PushKind;
use App\Modules\Notifications\Support\PushNotifier;
use App\Modules\Surveys\Events\SurveyInvitationsSent;

/**
 * A survey's link went out to these people: each gets the notice that they have a survey pending. Only the kind travels; which survey
 * it is the person sees in their portal.
 */
final readonly class NotifySurveyPending
{
    public function __construct(private PushNotifier $notifier) {}

    public function handle(SurveyInvitationsSent $event): void
    {
        $this->notifier->notifyEach($event->employeeIds, PushKind::SurveyPending);
    }
}
