<?php

declare(strict_types=1);

namespace App\Modules\Assistant\Support\Readers;

use App\Modules\Assistant\Contracts\ComplianceReader;
use App\Modules\Assistant\Data\AssistantScope;
use App\Modules\Assistant\Data\ComplianceStatus;
use App\Modules\Assistant\Support\PanelLinks;
use App\Modules\Attendance\Contracts\AttendanceStanding;
use App\Modules\Attendance\Data\AttendanceSetup;

/**
 * Asistencia by what RH's panel asks of it: the policy reviewed, a schedule for each person, the corrections and the
 * disputed weeks that wait, and the marks made without a connection that need review (flags, or over a week old).
 * Pending while any is missing, up to date otherwise. Then, only to inform, today (who has not arrived, who came late and
 * yesterday's days with no end), this week's overtime against the year's cap and whose schedule no longer says how they
 * work («Desfasados»). Counts only: never whose mark, hours or reason.
 */
final readonly class AttendanceReader implements ComplianceReader
{
    public function __construct(private AttendanceStanding $attendance, private PanelLinks $links) {}

    public function status(AssistantScope $scope): ComplianceStatus
    {
        $setup = $this->attendance->current();
        $summary = implode(' ', array_filter([
            $setup->policyReviewed ? null : 'Aún no revisas la política del registro de jornada.',
            $setup->unscheduled === 0 ? null : trans_choice('{1} :count persona no tiene horario|[2,*] :count personas no tienen horario', $setup->unscheduled).'.',
            $setup->pendingCorrections === 0 ? null : 'Hay '.trans_choice('{1} :count solicitud|[2,*] :count solicitudes', $setup->pendingCorrections).' de corrección por atender.',
            $setup->disputedWeeks === 0 ? null : 'Hay '.trans_choice('{1} :count semana objetada|[2,*] :count semanas objetadas', $setup->disputedWeeks).' por resolver.',
            $setup->offlineNeedsReview === 0 ? null : 'Hay '.trans_choice('{1} :count marca sin conexión|[2,*] :count marcas sin conexión', $setup->offlineNeedsReview).' por verificar con banderas o con más de '.config()->integer('attendance.offline.review_age_days').' días.',
        ]));

        // What only informs: it never makes attendance wait on RH nor changes where it sends.
        $told = $summary === '' ? 'Tu política está revisada, todas las personas tienen horario y no hay correcciones ni objeciones por atender ni marcas sin conexión por verificar.' : $summary;
        $told = implode(' ', array_filter([$told, self::today($setup), self::overtime($setup), self::drifted($setup)]));

        return match (true) { // @pest-mutate-ignore: TrueToFalse
            $setup->pendingCorrections > 0 => new ComplianceStatus('attendance', 'Asistencia', 'pending', 'Pendiente', $told, $this->links->attendanceCorrections()),
            $setup->disputedWeeks > 0 => new ComplianceStatus('attendance', 'Asistencia', 'pending', 'Pendiente', $told, $this->links->attendanceDisputes()),
            $setup->offlineNeedsReview > 0 => new ComplianceStatus('attendance', 'Asistencia', 'pending', 'Pendiente', $told, $this->links->attendanceOfflineMarks()),
            $summary !== '' => new ComplianceStatus('attendance', 'Asistencia', 'pending', 'Pendiente', $told, $this->links->attendanceSetup()),
            default => new ComplianceStatus('attendance', 'Asistencia', 'up_to_date', 'Al día', $told, $this->links->attendance()),
        };
    }

    /** «Hoy: 2 personas sin llegar, 1 con retardo y 1 jornada de ayer sin salida.»; null with none of the three. */
    private static function today(AttendanceSetup $setup): ?string
    {
        $parts = array_values(array_filter([
            $setup->notArrivedToday === 0 ? null : trans_choice('{1} :count persona sin llegar|[2,*] :count personas sin llegar', $setup->notArrivedToday),
            $setup->lateToday === 0 ? null : $setup->lateToday.' con retardo',
            $setup->openYesterday === 0 ? null : trans_choice('{1} :count jornada de ayer sin salida|[2,*] :count jornadas de ayer sin salida', $setup->openYesterday),
        ]));
        $last = array_pop($parts);

        return $last === null ? null : 'Hoy: '.($parts === [] ? $last : implode(', ', $parts).' y '.$last).'.';
    }

    /** How many work, the last 4 weeks, more than 30 min a day away from their schedule; null with nobody. */
    private static function drifted(AttendanceSetup $setup): ?string
    {
        return $setup->driftedSchedules === 0 ? null : trans_choice('{1} :count persona trabaja|[2,*] :count personas trabajan', $setup->driftedSchedules)
            .' en promedio más de 30 min al día lejos de su horario en las últimas 4 semanas: revisa «Desfasados» en Horarios.';
    }

    /** Who this week is near the year's weekly cap of overtime, and who went over it; null with nobody. */
    private static function overtime(AttendanceSetup $setup): ?string
    {
        return implode(' ', array_filter([
            $setup->nearOvertimeCap === 0 ? null : 'Esta semana '.trans_choice('{1} :count persona está|[2,*] :count personas están', $setup->nearOvertimeCap).' cerca del tope semanal de horas extra.',
            $setup->overOvertimeCap === 0 ? null : trans_choice('{1} :count persona rebasó|[2,*] :count personas rebasaron', $setup->overOvertimeCap).' el tope semanal de horas extra esta semana.',
        ])) ?: null;
    }
}
