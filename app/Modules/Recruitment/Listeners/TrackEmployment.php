<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Listeners;

use App\Modules\Organization\Events\EmployeeDeactivated;
use App\Modules\Organization\Events\EmployeeReactivated;
use App\Modules\Recruitment\Enums\Disposition;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;

/**
 * Whom the company hired keeps their recruitment data while they work there (design §6.9, I4): when they leave, the day
 * their employment ended, as Organization announces it, goes on their candidate, and the company's retention runs from
 * it (Candidate::subjectToRetention, Retention). Coming back clears it. Runs in the company the event names.
 */
final readonly class TrackEmployment
{
    public function handle(EmployeeDeactivated|EmployeeReactivated $event): void
    {
        // The start of the day they left, on the company's clock; null while they work here.
        $endedAt = $event instanceof EmployeeDeactivated
            ? CarbonImmutable::parse($event->effectiveOn->toDateString(), config()->string('app.display_timezone'))->utc()
            : null;
        $hired = Application::query()->withoutGlobalScopes()->select('candidate_id')->where('tenant_id', $event->tenantId)
            ->where('employee_id', $event->employeeId)->where('disposition', Disposition::Hired);
        $changed = Candidate::query()->withoutGlobalScopes()->where('tenant_id', $event->tenantId)->whereIn('id', $hired)
            ->update(['employment_ended_at' => $endedAt]);

        if ($changed > 0) {
            Log::info($endedAt === null ? 'recruitment.employment_resumed' : 'recruitment.employment_ended', ['employee_id' => $event->employeeId, 'candidates' => $changed]);
        }
    }
}
