<?php

declare(strict_types=1);

namespace App\Modules\Assistant\Support\Readers;

use App\Modules\Assistant\Contracts\ComplianceReader;
use App\Modules\Assistant\Data\AssistantScope;
use App\Modules\Assistant\Data\ComplianceStatus;
use App\Modules\Assistant\Support\PanelLinks;
use App\Modules\Attendance\Contracts\AttendanceStanding;
use App\Modules\Attendance\Data\AttendanceSetup;
use Carbon\CarbonImmutable;

/**
 * Asistencia by what RH's panel asks of it: the policy reviewed, a zone in each center that needs one, a schedule for each
 * person, the corrections and the disputed weeks that wait, the marks made without a connection that need review (flags,
 * or over a week old), the days with overtime to authorize (criterio 2.10) and, of the week that last ended, the people
 * who broke a limit of arts. 66 or 68 and those who have not confirmed it. Pending while any is missing, up to date
 * otherwise. Then, only to inform, today (who has not arrived, who came late and yesterday's days with no end), this week's
 * overtime against the year's cap and against the internal cap of each one's center (2.3), whose schedule no longer says
 * how they work («Desfasados»), how many centers mark by rules of their own (criterio 4.1) and how many people may also
 * mark in another center (4.2), how many have a badge for the center's tablet and marked there this week, and how many returns
 * to work there were this week after a day closed with its end (5.2). People without the CURP the record for the authority
 * asks (Disposiciones de la STPS, Cuarta III) leave it pending, with the day it is due. Counts only: never whose mark, hours or reason.
 */
final readonly class AttendanceReader implements ComplianceReader
{
    public function __construct(private AttendanceStanding $attendance, private PanelLinks $links) {}

    public function status(AssistantScope $scope): ComplianceStatus
    {
        $setup = $this->attendance->current();
        $summary = implode(' ', array_filter([
            self::withoutCurp($setup),
            $setup->policyReviewed ? null : 'Aún no revisas la política del registro de jornada.',
            $setup->centersWithoutZones === 0 ? null : trans_choice('{1} :count centro no tiene zona para marcar|[2,*] :count centros no tienen zona para marcar', $setup->centersWithoutZones).'.',
            $setup->unscheduled === 0 ? null : trans_choice('{1} :count persona no tiene horario|[2,*] :count personas no tienen horario', $setup->unscheduled).'.',
            $setup->pendingCorrections === 0 ? null : 'Hay '.trans_choice('{1} :count corrección de día|[2,*] :count correcciones de día', $setup->pendingCorrections).' por atender.',
            $setup->disputedWeeks === 0 ? null : 'Hay '.trans_choice('{1} :count semana objetada|[2,*] :count semanas objetadas', $setup->disputedWeeks).' por resolver.',
            $setup->offlineNeedsReview === 0 ? null : 'Hay '.trans_choice('{1} :count marca sin conexión|[2,*] :count marcas sin conexión', $setup->offlineNeedsReview).' por verificar con banderas o con más de '.config()->integer('attendance.offline.review_age_days').' días.',
            $setup->overtimeToAuthorize === 0 ? null : 'Hay '.trans_choice('{1} :count día de horas extra|[2,*] :count días de horas extra', $setup->overtimeToAuthorize).' por autorizar.',
            $setup->overLimits === 0 ? null : 'La semana pasada '.trans_choice('{1} :count persona rebasó|[2,*] :count personas rebasaron', $setup->overLimits).' un tope de los arts. 66 y 68.',
            $setup->unconfirmedWeeks === 0 ? null : trans_choice('{1} :count persona no ha confirmado|[2,*] :count personas no han confirmado', $setup->unconfirmedWeeks).' su semana pasada.',
        ]));

        // What only informs: it never makes attendance wait on RH nor changes where it sends.
        $told = $summary === '' ? 'Tu política está revisada, todos los centros tienen zona, todas las personas tienen horario y CURP, la semana pasada nadie rebasó los topes de los arts. 66 y 68 ni quedó sin confirmar, y no hay correcciones ni objeciones por atender ni marcas sin conexión por verificar.' : $summary;
        $told = implode(' ', array_filter([$told, self::today($setup), self::overtime($setup), self::drifted($setup), self::ownRules($setup), self::moreCenters($setup), self::returns($setup), self::tablet($setup)]));

        return match (true) { // @pest-mutate-ignore: TrueToFalse
            $setup->pendingCorrections > 0 => new ComplianceStatus('attendance', 'Asistencia', 'pending', 'Pendiente', $told, $this->links->attendanceCorrections()),
            $setup->disputedWeeks > 0 => new ComplianceStatus('attendance', 'Asistencia', 'pending', 'Pendiente', $told, $this->links->attendanceDisputes()),
            $setup->offlineNeedsReview > 0 => new ComplianceStatus('attendance', 'Asistencia', 'pending', 'Pendiente', $told, $this->links->attendanceOfflineMarks()),
            $setup->overtimeToAuthorize > 0 => new ComplianceStatus('attendance', 'Asistencia', 'pending', 'Pendiente', $told, $this->links->attendanceOvertime()),
            $setup->overLimits > 0 => new ComplianceStatus('attendance', 'Asistencia', 'pending', 'Pendiente', $told, $this->links->attendanceAtRisk()),
            $setup->unconfirmedWeeks > 0 => new ComplianceStatus('attendance', 'Asistencia', 'pending', 'Pendiente', $told, $this->links->attendanceUnconfirmed()),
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

    /** How many centers have rules of their own: of zone or QR, or of tolerance or overtime (criterio 4.1); null with none. */
    private static function ownRules(AttendanceSetup $setup): ?string
    {
        return $setup->centersWithOwnRules === 0 ? null : trans_choice('{1} :count centro tiene|[2,*] :count centros tienen', $setup->centersWithOwnRules).' reglas propias de zona, QR, tolerancia u horas extra.';
    }

    /** How many people may also mark in another center besides their own (criterio 4.2); null with nobody. */
    private static function moreCenters(AttendanceSetup $setup): ?string
    {
        return $setup->peopleInMoreCenters === 0 ? null : trans_choice('{1} :count persona puede|[2,*] :count personas pueden', $setup->peopleInMoreCenters).' marcar también en otro centro además del suyo.';
    }

    /**
     * How many people have no CURP, which the record for the authority asks (Disposiciones de la STPS, Cuarta III), and
     * since when, by the company's size (Transitorio Segundo), with the days left; null with nobody. Never who.
     */
    private static function withoutCurp(AttendanceSetup $setup): ?string
    {
        if ($setup->withoutCurp === 0) {
            return null;
        }

        $since = $setup->curpDue === null ? '' : ' desde el '.CarbonImmutable::parse($setup->curpDue)->isoFormat('D [de] MMMM [de] YYYY');
        $left = $setup->curpDaysLeft === null || $setup->curpDaysLeft === 0 ? '' : ' ('.trans_choice('{1} queda :count día|[2,*] quedan :count días', $setup->curpDaysLeft).')';

        return trans_choice('{1} :count persona no tiene CURP registrada|[2,*] :count personas no tienen CURP registrada', $setup->withoutCurp).": el registro de la jornada que entregas a la autoridad la pide{$since}{$left}.";
    }

    /** How many starts of this week returned to work after a day closed with its end (criterio 5.2); null with none. Never whose nor why. */
    private static function returns(AttendanceSetup $setup): ?string
    {
        return $setup->returnsThisWeek === 0 ? null : 'Esta semana hubo '.trans_choice('{1} :count regreso a trabajar|[2,*] :count regresos a trabajar', $setup->returnsThisWeek).' después de marcar la salida.';
    }

    /** How many people have a badge for the center's tablet and how many marks were made there this week (criterio 4.2); null with neither. */
    private static function tablet(AttendanceSetup $setup): ?string
    {
        if ($setup->peopleWithBadge === 0 && $setup->tabletMarksThisWeek === 0) {
            return null;
        }

        return trans_choice('{0} Nadie tiene|{1} :count persona tiene|[2,*] :count personas tienen', $setup->peopleWithBadge).' gafete para la tableta del centro; esta semana '
            .trans_choice('{0} no se hizo ninguna marca|{1} se hizo :count marca|[2,*] se hicieron :count marcas', $setup->tabletMarksThisWeek).' en la tableta.';
    }

    /** Who this week is near the year's weekly cap of overtime, who went over it, and who went past their center's internal cap; null with nobody. */
    private static function overtime(AttendanceSetup $setup): ?string
    {
        return implode(' ', array_filter([
            $setup->nearOvertimeCap === 0 ? null : 'Esta semana '.trans_choice('{1} :count persona está|[2,*] :count personas están', $setup->nearOvertimeCap).' cerca del tope semanal de horas extra.',
            $setup->overOvertimeCap === 0 ? null : trans_choice('{1} :count persona rebasó|[2,*] :count personas rebasaron', $setup->overOvertimeCap).' el tope semanal de horas extra esta semana.',
            $setup->overInternalCap === 0 ? null : 'Esta semana '.trans_choice('{1} :count persona pasó|[2,*] :count personas pasaron', $setup->overInternalCap).' el tope interno de horas extra de su centro.',
        ])) ?: null;
    }
}
