<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Actions;

use App\Modules\Surveys\Enums\ApplicationStatus;
use App\Modules\Surveys\Models\Invitation;
use Illuminate\Support\Facades\Log;

/**
 * A person no longer works in the company while an application by roster of theirs is scheduled or open: their link stops
 * working, nothing still queued reaches them and no reminder goes to them. What they answered stays.
 */
final class CancelInvitation
{
    /**
     * @return int how many links were cancelled.
     */
    public function handle(string $employeeId): int
    {
        $cancelled = Invitation::query()
            ->where('employee_id', $employeeId)
            ->where('answered', false)
            ->where('cancelled', false)
            ->whereHas('application', fn ($application) => $application->whereIn('status', [ApplicationStatus::Scheduled, ApplicationStatus::Open]))
            ->update(['cancelled' => true]);

        if ($cancelled > 0) {
            Log::info('surveys.invitation_cancelled', ['employee_id' => $employeeId, 'invitations' => $cancelled]);
        }

        return $cancelled;
    }
}
