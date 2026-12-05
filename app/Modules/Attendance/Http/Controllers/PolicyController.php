<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Http\Controllers;

use App\Modules\Attendance\Actions\SavePolicy;
use App\Modules\Attendance\Http\Requests\PolicyRequest;
use App\Modules\Attendance\Models\AttendanceCenterMode;
use App\Modules\Attendance\Support\CompanyPolicy;
use App\Modules\Attendance\Support\LegalLimits;
use App\Modules\Tenancy\Contracts\Timezones;
use App\Modules\Tenancy\Contracts\WorkCenters;
use App\Modules\Tenancy\Data\WorkCenterSummary;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The company's policy of the registro (criterios 4.1 to 4.4 and 7.1): owner, hr and viewer read it, owner and hr change it.
 * While none is saved the page shows the defaults it starts with.
 */
final readonly class PolicyController
{
    public function show(WorkCenters $workCenters, Timezones $timezones): Response
    {
        Gate::authorize('view-attendance');
        $policy = CompanyPolicy::current();
        $field = AttendanceCenterMode::fieldCenters();
        $own = AttendanceCenterMode::withOwnRules();
        $inUse = array_filter($workCenters->all(), fn (WorkCenterSummary $center): bool => ! $center->archived);

        return Inertia::render('attendance/policy', [
            'policy' => [
                'outOfZone' => $policy->out_of_zone->value,
                'maxAccuracyM' => $policy->max_accuracy_m,
                'requireQrOnsite' => $policy->require_qr_onsite,
                'requireQrBreaks' => $policy->require_qr_breaks,
                'trustedMayUseBrowser' => $policy->trusted_may_use_browser,
                'retentionMonths' => $policy->retention_months,
                'lateToleranceMinutes' => $policy->late_tolerance_minutes,
                'overtimeRequiresAuthorization' => $policy->overtime_requires_authorization,
                'internalOvertimeCapHours' => $policy->internal_overtime_cap_hours,
            ],
            // The most an internal cap may be: the legal weekly cap of the year in course where the company is (criterio 2.3).
            'legalOvertimeCapHours' => intdiv(LegalLimits::weeklyOvertimeCapMinutes(CarbonImmutable::now($timezones->forTenant())->year), 60),
            'saved' => $policy->exists,
            // The centers in use that mark in the field instead of by this policy.
            'fieldCenters' => count(array_filter($inUse, fn (WorkCenterSummary $center): bool => isset($field[$center->id]))),
            // «Los centros pueden cambiarla» (criterio 4.1): the owner moves it; the centers in use that keep a rule of their own.
            'centerRules' => [
                'allowed' => $policy->centers_may_override,
                'canChange' => Gate::allows('manage-members'),
                'centers' => count(array_filter($inUse, fn (WorkCenterSummary $center): bool => isset($own[$center->id]))),
            ],
            'canManage' => Gate::allows('manage-attendance'),
        ]);
    }

    public function update(PolicyRequest $request, SavePolicy $save): RedirectResponse
    {
        $save->handle($request->outOfZone(), $request->maxAccuracy(), $request->requireQrOnsite(), $request->trustedMayUseBrowser(), $request->retentionMonths(), $request->lateToleranceMinutes(), $request->requireQrBreaks(), $request->overtimeRequiresAuthorization(), $request->internalOvertimeCapHours());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Política guardada. Aplica desde la siguiente marca.']);

        return back();
    }
}
