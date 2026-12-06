import { dayMonth } from '@/lib/attendance/week-fold';
import { dayTitle, duration } from '@/lib/attendance/week-text';
import type { OvertimeDayRow, OvertimeState, OvertimeTab } from '@/types';

type Verdict = Exclude<OvertimeState, 'pending'>;

const BADGES: Record<
    OvertimeState,
    { label: string; variant: 'warning' | 'success' | 'destructive' }
> = {
    pending: { label: 'Por autorizar', variant: 'warning' },
    authorized: { label: 'Autorizado', variant: 'success' },
    not_authorized: { label: 'No autorizado', variant: 'destructive' },
};

/** «Lun 30 nov». */
export function overtimeDay(date: string): string {
    return `${dayTitle(date).slice(0, 3)} ${dayMonth(date)}`;
}

/** A day of the queue: one person, one date. */
export function overtimeKey(
    day: Pick<OvertimeDayRow, 'employeeId' | 'date'>,
): string {
    return `${day.employeeId}|${day.date}`;
}

/** What the chosen days add up to: «3 h 10 min». */
export function overtimeTotal(
    days: readonly Pick<OvertimeDayRow, 'minutes'>[],
): string {
    return duration(days.reduce((sum, day) => sum + day.minutes, 0));
}

export function overtimeBadge(status: OvertimeState) {
    return BADGES[status];
}

/** The dialog that asks the reason of a decision (board Motivo): of one day, its person, day and time; of several, how many. */
export function decisionWords(
    verdict: Verdict,
    days: readonly Pick<OvertimeDayRow, 'name' | 'date' | 'minutes'>[],
) {
    const no = verdict === 'not_authorized' ? 'No a' : 'A';
    const first = days[0];
    const what =
        days.length === 1 && first !== undefined
            ? `${first.name} · ${dayTitle(first.date).split(' ')[0]?.toLowerCase() ?? ''} ${dayMonth(first.date)} · ${duration(first.minutes)}`
            : `${days.length} días elegidos · ${overtimeTotal(days)}`;

    return {
        title:
            days.length === 1
                ? `${no}utorizar el extra`
                : `${no}utorizar ${days.length} días de extra`,
        /** What is decided, computed here: the dialog hides it from the recording. */
        what,
        rest: `. Las horas quedan registradas y el reporte las marca como ${verdict === 'not_authorized' ? 'no autorizadas' : 'autorizadas'}. ${days.length === 1 ? 'La persona lee' : 'Cada persona lee'} tu motivo.`,
        submit: `${no}utorizar extra`,
    };
}

/** The address of the queue as the server reads it: only what differs from Pendientes without a search. */
export function overtimeQuery(filters: { q: string; tab: OvertimeTab }): {
    search?: string;
    tab?: string;
} {
    const search = filters.q.trim();

    return {
        ...(search === '' ? {} : { search }),
        ...(filters.tab === 'pending' ? {} : { tab: filters.tab }),
    };
}
