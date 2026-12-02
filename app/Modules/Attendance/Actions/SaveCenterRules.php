<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Actions;

use App\Actions\RecordAudit;
use App\Modules\Attendance\Enums\CenterMode;
use App\Modules\Attendance\Enums\OutOfZoneRule;
use App\Modules\Attendance\Exceptions\CenterRulesRefused;
use App\Modules\Attendance\Exceptions\WorkCenterNotAvailable;
use App\Modules\Attendance\Models\AttendanceCenterMode;
use App\Modules\Attendance\Models\AttendancePolicy;
use App\Modules\Attendance\Models\AttendanceZone;
use App\Modules\Attendance\Support\CenterPolicy;
use App\Modules\Attendance\Support\CompanyPolicy;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use App\Modules\Tenancy\Contracts\WorkCenters;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Sets a center's own rules (criterio 4.1, 4.2 and 4.2.1): out of zone, the QR on the start and end, the QR on the breaks;
 * null inherits the company's. Loosening what is in effect (from blocking to allowing, or no longer asking a QR, going back
 * to a looser company's rule too) needs a written reason; the audit trail keeps the before and after in effect, and the
 * reason when it loosened. A center without zones never stops asking for the QR, and in the field none applies. The reason
 * never reaches the log.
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
    public function handle(string $workCenterId, ?OutOfZoneRule $outOfZone, ?bool $qrOnsite, ?bool $qrBreaks, ?string $reason): AttendanceCenterMode
    {
        $loosened = DB::transaction(function () use ($workCenterId, $outOfZone, $qrOnsite, $qrBreaks, $reason): bool {
            if ($this->workCenters->lockActive($workCenterId) === null) {
                throw new WorkCenterNotAvailable;
            }

            $company = CompanyPolicy::current();
            $rules = AttendanceCenterMode::query()->firstOrNew(['work_center_id' => $workCenterId], ['tenant_id' => $this->tenant->id(), 'mode' => CenterMode::Company]);
            $this->refuseLocked($rules, $workCenterId, $qrOnsite, $qrBreaks);
            $before = self::inEffect(CenterPolicy::merge($company, $rules));
            $rules->fill(['out_of_zone' => $outOfZone, 'require_qr_onsite' => $qrOnsite, 'require_qr_breaks' => $qrBreaks]);
            $after = self::inEffect(CenterPolicy::merge($company, $rules));
            $loosened = self::loosens($before, $after);

            if ($loosened && ($reason === null || trim($reason) === '')) {
                throw new CenterRulesRefused('reason', self::REASON_REQUIRED);
            }

            $rules->save();
            $this->audit->handle('attendance.center_rules_saved', $rules, [
                'work_center_id' => $workCenterId,
                'before' => $before,
                'after' => $after,
                'loosened' => $loosened,
                ...($loosened ? ['reason' => $reason] : []),
            ]);

            return $loosened;
        });

        // Never the reason: it is RH's own words.
        Log::info('attendance.center_rules_saved', ['work_center_id' => $workCenterId, 'loosened' => $loosened]);

        return AttendanceCenterMode::query()->where('work_center_id', $workCenterId)->sole();
    }

    /** @throws CenterRulesRefused */
    private function refuseLocked(AttendanceCenterMode $rules, string $workCenterId, ?bool $qrOnsite, ?bool $qrBreaks): void
    {
        if ($rules->mode === CenterMode::Field) {
            throw new CenterRulesRefused('rules', self::FIELD);
        }

        $dropped = $qrOnsite === false ? 'require_qr_onsite' : ($qrBreaks === false ? 'require_qr_breaks' : null);

        if ($dropped !== null && ! AttendanceZone::query()->where('work_center_id', $workCenterId)->exists()) {
            throw new CenterRulesRefused($dropped, self::NO_ZONES);
        }
    }

    /** @return array{out_of_zone: string, require_qr_onsite: bool, require_qr_breaks: bool} */
    private static function inEffect(AttendancePolicy $policy): array
    {
        return ['out_of_zone' => $policy->out_of_zone->value, 'require_qr_onsite' => $policy->require_qr_onsite, 'require_qr_breaks' => $policy->require_qr_breaks];
    }

    /**
     * @param  array{out_of_zone: string, require_qr_onsite: bool, require_qr_breaks: bool}  $before
     * @param  array{out_of_zone: string, require_qr_onsite: bool, require_qr_breaks: bool}  $after
     */
    private static function loosens(array $before, array $after): bool
    {
        return ($before['out_of_zone'] === OutOfZoneRule::Block->value && $after['out_of_zone'] === OutOfZoneRule::AllowAndFlag->value)
            || ($before['require_qr_onsite'] && ! $after['require_qr_onsite'])
            || ($before['require_qr_breaks'] && ! $after['require_qr_breaks']);
    }
}
