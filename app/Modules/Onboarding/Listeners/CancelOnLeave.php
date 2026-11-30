<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Listeners;

use App\Modules\Onboarding\Enums\FileStatus;
use App\Modules\Onboarding\Models\OnboardingFile;
use App\Modules\Organization\Events\EmployeeDeactivated;
use Illuminate\Support\Facades\Log;

/**
 * Someone who leaves while their onboarding is still open leaves it cancelled (I3): nobody could finish it, it no longer
 * counts in «Ingresos» nor for Humi, and a rehire opens a fresh one instead of inheriting it. Runs inside the transaction
 * that deactivates them, in the company the event names.
 */
final readonly class CancelOnLeave
{
    public function handle(EmployeeDeactivated $event): void
    {
        $files = OnboardingFile::query()->withoutGlobalScopes()->where('tenant_id', $event->tenantId)->where('employee_id', $event->employeeId)
            ->whereIn('status', FileStatus::OPEN)->pluck('id');

        foreach ($files as $fileId) {
            OnboardingFile::query()->withoutGlobalScopes()->whereKey($fileId)->update(['status' => FileStatus::Cancelled, 'updated_at' => now()]);
            Log::info('onboarding.file_cancelled', ['file_id' => $fileId, 'employee_id' => $event->employeeId]);
        }
    }
}
