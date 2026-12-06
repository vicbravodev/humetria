<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Actions;

use App\Actions\RecordAudit;
use App\Modules\Attendance\Enums\OutOfZoneRule;
use App\Modules\Attendance\Jobs\SyncOvertime;
use App\Modules\Attendance\Models\AttendancePolicy;
use App\Modules\Attendance\Support\OvertimeRules;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Saves the company's one policy. It decides how strong the evidence of every mark is, so each change goes to the audit
 * trail. Turning on the authorization of overtime where nobody had to authorize brings the whole history of the days with
 * overtime up to the marks (SyncOvertime).
 */
final readonly class SavePolicy
{
    public function __construct(private CurrentTenant $tenant, private RecordAudit $audit) {}

    public function handle(OutOfZoneRule $outOfZone, int $maxAccuracyM, bool $requireQrOnsite, bool $trustedMayUseBrowser, int $retentionMonths, int $lateToleranceMinutes = 10, bool $requireQrBreaks = false, bool $overtimeRequiresAuthorization = false, ?int $internalOvertimeCapHours = null): AttendancePolicy
    {
        $turnsOn = $overtimeRequiresAuthorization && ! OvertimeRules::anyRequires();
        $policy = DB::transaction(function () use ($outOfZone, $maxAccuracyM, $requireQrOnsite, $requireQrBreaks, $trustedMayUseBrowser, $retentionMonths, $lateToleranceMinutes, $overtimeRequiresAuthorization, $internalOvertimeCapHours): AttendancePolicy {
            $policy = AttendancePolicy::query()->updateOrCreate(['tenant_id' => $this->tenant->id()], [
                'out_of_zone' => $outOfZone,
                'max_accuracy_m' => $maxAccuracyM,
                'require_qr_onsite' => $requireQrOnsite,
                'require_qr_breaks' => $requireQrBreaks,
                'trusted_may_use_browser' => $trustedMayUseBrowser,
                'retention_months' => $retentionMonths,
                'late_tolerance_minutes' => $lateToleranceMinutes,
                'overtime_requires_authorization' => $overtimeRequiresAuthorization,
                'internal_overtime_cap_hours' => $internalOvertimeCapHours,
            ]);
            $this->audit->handle('attendance.policy_saved', $policy, $policy->only(['out_of_zone', 'max_accuracy_m', 'require_qr_onsite', 'require_qr_breaks', 'trusted_may_use_browser', 'retention_months', 'late_tolerance_minutes', 'overtime_requires_authorization', 'internal_overtime_cap_hours']));

            return $policy;
        });

        Log::info('attendance.policy_saved', ['policy_id' => $policy->id]);

        if ($turnsOn) {
            SyncOvertime::dispatch($this->tenant->id());
        }

        return $policy;
    }
}
