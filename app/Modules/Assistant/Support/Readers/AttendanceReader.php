<?php

declare(strict_types=1);

namespace App\Modules\Assistant\Support\Readers;

use App\Modules\Assistant\Contracts\ComplianceReader;
use App\Modules\Assistant\Data\AssistantScope;
use App\Modules\Assistant\Data\ComplianceStatus;
use App\Modules\Assistant\Support\PanelLinks;
use App\Modules\Attendance\Contracts\AttendanceStanding;

/**
 * Asistencia by what RH's panel asks of it: the policy reviewed, a zone in each center that needs one, a schedule for each
 * person, the corrections and the disputed weeks that wait, the marks made without a connection that need review (flags,
 * or over a week old) and, of the week that last ended, the people who broke a limit of arts. 66 or 68 and those who
 * have not confirmed it. Pending while any is missing, up to date otherwise. Counts only: never whose mark, hours or reason.
 */
final readonly class AttendanceReader implements ComplianceReader
{
    public function __construct(private AttendanceStanding $attendance, private PanelLinks $links) {}

    public function status(AssistantScope $scope): ComplianceStatus
    {
        $setup = $this->attendance->current();
        $summary = implode(' ', array_filter([
            $setup->policyReviewed ? null : 'Aún no revisas la política del registro de jornada.',
            $setup->centersWithoutZones === 0 ? null : trans_choice('{1} :count centro no tiene zona para marcar|[2,*] :count centros no tienen zona para marcar', $setup->centersWithoutZones).'.',
            $setup->unscheduled === 0 ? null : trans_choice('{1} :count persona no tiene horario|[2,*] :count personas no tienen horario', $setup->unscheduled).'.',
            $setup->pendingCorrections === 0 ? null : 'Hay '.trans_choice('{1} :count solicitud|[2,*] :count solicitudes', $setup->pendingCorrections).' de corrección por atender.',
            $setup->disputedWeeks === 0 ? null : 'Hay '.trans_choice('{1} :count semana objetada|[2,*] :count semanas objetadas', $setup->disputedWeeks).' por resolver.',
            $setup->offlineNeedsReview === 0 ? null : 'Hay '.trans_choice('{1} :count marca sin conexión|[2,*] :count marcas sin conexión', $setup->offlineNeedsReview).' por verificar con banderas o con más de '.config()->integer('attendance.offline.review_age_days').' días.',
            $setup->overLimits === 0 ? null : 'La semana pasada '.trans_choice('{1} :count persona rebasó|[2,*] :count personas rebasaron', $setup->overLimits).' un tope de los arts. 66 y 68.',
            $setup->unconfirmedWeeks === 0 ? null : trans_choice('{1} :count persona no ha confirmado|[2,*] :count personas no han confirmado', $setup->unconfirmedWeeks).' su semana pasada.',
        ]));

        return match (true) { // @pest-mutate-ignore: TrueToFalse
            $setup->pendingCorrections > 0 => new ComplianceStatus('attendance', 'Asistencia', 'pending', 'Pendiente', $summary, $this->links->attendanceCorrections()),
            $setup->disputedWeeks > 0 => new ComplianceStatus('attendance', 'Asistencia', 'pending', 'Pendiente', $summary, $this->links->attendanceDisputes()),
            $setup->offlineNeedsReview > 0 => new ComplianceStatus('attendance', 'Asistencia', 'pending', 'Pendiente', $summary, $this->links->attendanceOfflineMarks()),
            $setup->overLimits > 0 => new ComplianceStatus('attendance', 'Asistencia', 'pending', 'Pendiente', $summary, $this->links->attendanceAtRisk()),
            $setup->unconfirmedWeeks > 0 => new ComplianceStatus('attendance', 'Asistencia', 'pending', 'Pendiente', $summary, $this->links->attendanceUnconfirmed()),
            $summary !== '' => new ComplianceStatus('attendance', 'Asistencia', 'pending', 'Pendiente', $summary, $this->links->attendanceSetup()),
            default => new ComplianceStatus('attendance', 'Asistencia', 'up_to_date', 'Al día', 'Tu política está revisada, todos los centros tienen zona, todas las personas tienen horario, la semana pasada nadie rebasó los topes de los arts. 66 y 68 ni quedó sin confirmar, y no hay correcciones ni objeciones por atender ni marcas sin conexión por verificar.', $this->links->attendance()),
        };
    }
}
