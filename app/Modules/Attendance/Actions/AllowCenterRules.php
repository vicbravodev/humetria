<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Actions;

use App\Actions\RecordAudit;
use App\Modules\Attendance\Models\AttendancePolicy;
use App\Modules\Attendance\Support\CompanyPolicy;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * «Los centros pueden cambiarla» (criterio 4.1): whether the company's centers may keep their own rule out of zone and of
 * the QR. Off, every center goes by the company's policy and what it kept of its own stays, unapplied. A company that never
 * saved its policy gets it with its defaults. The audit trail keeps the before and after.
 */
final readonly class AllowCenterRules
{
    public function __construct(private CurrentTenant $tenant, private RecordAudit $audit) {}

    public function handle(bool $allowed): AttendancePolicy
    {
        $policy = DB::transaction(function () use ($allowed): AttendancePolicy {
            $before = CompanyPolicy::current()->centers_may_override;
            $policy = AttendancePolicy::query()->updateOrCreate(['tenant_id' => $this->tenant->id()], ['centers_may_override' => $allowed]);
            $this->audit->handle('attendance.center_rules_allowed', $policy, ['before' => ['centers_may_override' => $before], 'after' => ['centers_may_override' => $allowed]]);

            return $policy;
        });

        Log::info('attendance.center_rules_allowed', ['allowed' => $allowed]);

        return $policy;
    }
}
