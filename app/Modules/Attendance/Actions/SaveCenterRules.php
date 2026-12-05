<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Actions;

use App\Actions\RecordAudit;
use App\Modules\Attendance\Enums\CenterMode;
use App\Modules\Attendance\Enums\OutOfZoneRule;
use App\Modules\Attendance\Exceptions\CenterRulesRefused;
use App\Modules\Attendance\Exceptions\WorkCenterNotAvailable;
use App\Modules\Attendance\Jobs\SyncOvertime;
use App\Modules\Attendance\Models\AttendanceCenterMode;
use App\Modules\Attendance\Models\AttendancePolicy;
use App\Modules\Attendance\Models\AttendanceZone;
use App\Modules\Attendance\Support\CenterPolicy;
use App\Modules\Attendance\Support\CompanyPolicy;
use App\Modules\Attendance\Support\OvertimeRules;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use App\Modules\Tenancy\Contracts\WorkCenters;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Sets a center's own rules (criterio 4.1, 4.2 and 4.2.1): out of zone, the QR on the start and end, the QR on the breaks,
 * the tolerance of lateness, the authorization of overtime and the internal weekly cap (0: no cap); null inherits the
 * company's. Loosening what is in effect (from blocking to allowing, no longer asking a QR or an authorization, a higher
 * tolerance, a higher cap or none, going back to a looser company's rule too) needs a written reason; the audit trail keeps the before and after in effect, and the
 * reason when it loosened. A center without zones never stops asking for the QR. In the field zone and QR do not apply: a
 * center there takes only the other three and keeps the zone and QR it had. The reason never reaches the log. Asking to
 * authorize overtime where nobody had to brings the whole history of the days with overtime up to the marks (SyncOvertime).
 */
final readonly class SaveCenterRules
{
    public const string REASON_REQUIRED = 'Escribe por qué este centro afloja la regla: queda en la bitácora.';

    public const string NO_ZONES = 'Sin zonas, el QR es lo único que prueba dónde está la persona: este centro no puede dejar de pedirlo.';

    public const string FIELD = 'Este centro marca en campo: ahí no aplican las reglas de zona ni de QR.';

    public function __construct(private CurrentTenant $tenant, private WorkCenters $workCenters, private RecordAudit $audit) {}

    /**
     * @throws WorkCenterNotAvailable when the work center is archived or of another company
     * @throws CenterRulesRefused
     */
    public function handle(string $workCenterId, ?OutOfZoneRule $outOfZone, ?bool $qrOnsite, ?bool $qrBreaks, ?string $reason, ?int $lateTolerance = null, ?bool $requiresAuthorization = null, ?int $capHours = null): AttendanceCenterMode
    {
        $wasOff = $requiresAuthorization === true && ! OvertimeRules::anyRequires();
        $loosened = DB::transaction(function () use ($workCenterId, $outOfZone, $qrOnsite, $qrBreaks, $reason, $lateTolerance, $requiresAuthorization, $capHours): bool {
            if ($this->workCenters->lockActive($workCenterId) === null) {
                throw new WorkCenterNotAvailable;
            }

            $company = CompanyPolicy::current();
            $rules = AttendanceCenterMode::query()->firstOrNew(['work_center_id' => $workCenterId], ['tenant_id' => $this->tenant->id(), 'mode' => CenterMode::Company]);
            $this->refuseLocked($rules, $workCenterId, $outOfZone, $qrOnsite, $qrBreaks);
            $before = CenterPolicy::merge($company, $rules);
            // In the field zone and QR do not apply: what the center had stays for when it goes back to the company's mode.
            $rules->fill($rules->mode === CenterMode::Field ? [] : ['out_of_zone' => $outOfZone, 'require_qr_onsite' => $qrOnsite, 'require_qr_breaks' => $qrBreaks]);
            $rules->fill([
                'late_tolerance_minutes' => $lateTolerance,
                'overtime_requires_authorization' => $requiresAuthorization,
                'internal_overtime_cap_hours' => $capHours,
            ]);
            $after = CenterPolicy::merge($company, $rules);
            $loosened = self::loosens($before, $after);

            if ($loosened && ($reason === null || trim($reason) === '')) {
                throw new CenterRulesRefused('reason', self::REASON_REQUIRED);
            }

            $rules->save();
            $this->audit->handle('attendance.center_rules_saved', $rules, [
                'work_center_id' => $workCenterId,
                'before' => self::inEffect($before),
                'after' => self::inEffect($after),
                'loosened' => $loosened,
                ...($loosened ? ['reason' => $reason] : []),
            ]);

            return $loosened;
        });

        // Never the reason: it is RH's own words.
        Log::info('attendance.center_rules_saved', ['work_center_id' => $workCenterId, 'loosened' => $loosened]);

        if ($wasOff && OvertimeRules::anyRequires()) {
            SyncOvertime::dispatch($this->tenant->id());
        }

        return AttendanceCenterMode::query()->where('work_center_id', $workCenterId)->sole();
    }

    /** @throws CenterRulesRefused */
    private function refuseLocked(AttendanceCenterMode $rules, string $workCenterId, ?OutOfZoneRule $outOfZone, ?bool $qrOnsite, ?bool $qrBreaks): void
    {
        if ($rules->mode === CenterMode::Field && ($outOfZone !== null || $qrOnsite !== null || $qrBreaks !== null)) {
            throw new CenterRulesRefused('rules', self::FIELD);
        }

        $dropped = $qrOnsite === false ? 'require_qr_onsite' : ($qrBreaks === false ? 'require_qr_breaks' : null);

        if ($dropped !== null && ! AttendanceZone::query()->where('work_center_id', $workCenterId)->exists()) {
            throw new CenterRulesRefused($dropped, self::NO_ZONES);
        }
    }

    /** @return array{out_of_zone: string, require_qr_onsite: bool, require_qr_breaks: bool, late_tolerance_minutes: int, overtime_requires_authorization: bool, internal_overtime_cap_hours: int|null} */
    private static function inEffect(AttendancePolicy $policy): array
    {
        return [
            'out_of_zone' => $policy->out_of_zone->value,
            'require_qr_onsite' => $policy->require_qr_onsite,
            'require_qr_breaks' => $policy->require_qr_breaks,
            'late_tolerance_minutes' => $policy->late_tolerance_minutes,
            'overtime_requires_authorization' => $policy->overtime_requires_authorization,
            'internal_overtime_cap_hours' => $policy->internal_overtime_cap_hours,
        ];
    }

    private static function loosens(AttendancePolicy $before, AttendancePolicy $after): bool
    {
        return ($before->out_of_zone === OutOfZoneRule::Block && $after->out_of_zone === OutOfZoneRule::AllowAndFlag)
            || ($before->require_qr_onsite && ! $after->require_qr_onsite)
            || ($before->require_qr_breaks && ! $after->require_qr_breaks)
            || $after->late_tolerance_minutes > $before->late_tolerance_minutes
            || ($before->overtime_requires_authorization && ! $after->overtime_requires_authorization)
            // A cap is loosened when raised or dropped (null: no cap).
            || ($before->internal_overtime_cap_hours !== null && ($after->internal_overtime_cap_hours ?? PHP_INT_MAX) > $before->internal_overtime_cap_hours);
    }
}
