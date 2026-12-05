<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Listeners;

use App\Modules\Attendance\Events\OvertimeAnswerSent;
use App\Modules\Notifications\Enums\PushKind;
use App\Modules\Notifications\Support\PushNotifier;

/**
 * The person was told that RH reviewed their overtime: their phones get the notice too. It listens to the notice sent, not to
 * the decision, so several decisions in a few minutes make one notice.
 */
final readonly class NotifyOvertimeAnswered
{
    public function __construct(private PushNotifier $notifier) {}

    public function handle(OvertimeAnswerSent $event): void
    {
        $this->notifier->notify($event->employeeId, PushKind::OvertimeReviewed);
    }
}
