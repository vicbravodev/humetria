import type { RibbonDay } from '@/lib/attendance/week-ribbon';
import type { BarPart } from '@/lib/bar-part';
import { duration } from '@/lib/attendance/week-text';

export type OverviewFilters = {
    q: string;
    status: string;
    /** The Monday of the week shown; empty for the last one that ended. */
    week: string;
    /** The center the overview narrows to; empty for every center. */
    center: string;
};

/** The overview's address as the server reads it: only what differs from the default view. */
export function overviewQuery(
    filters: OverviewFilters,
): Partial<Record<keyof OverviewFilters, string>> {
    const q = filters.q.trim();

    return {
        ...(q === '' ? {} : { q }),
        ...(filters.status === 'all' ? {} : { status: filters.status }),
        ...(filters.week === '' ? {} : { week: filters.week }),
        ...(filters.center === '' ? {} : { center: filters.center }),
    };
}

const FLAGS: Record<string, string> = {
    day_over_12_hours: 'Un día de más de 12 h',
    daily_overtime_over_4: 'Más de 4 h extra en un día',
    overtime_days_over_4: 'Horas extra en más de 4 días',
    weekly_overtime_over_cap: 'Rebasó el tope semanal de horas extra',
    triple_cap_exceeded: 'Más de 4 h al triple en la semana',
};

/** A legal limit a week broke (arts. 66 and 68), as RH reads it in a row. */
export function flagLabel(flag: string): string {
    return FLAGS[flag] ?? 'Rebasó un tope legal';
}

/** «40 h», «8 h · 1 h 30 min extra», or «Sin horas» for a week with no marks. */
export function hoursText(ordinary: number, overtime: number): string {
    if (ordinary === 0 && overtime === 0) {
        return 'Sin horas';
    }

    return overtime === 0
        ? duration(ordinary)
        : `${duration(ordinary)} · ${duration(overtime)} extra`;
}

/**
 * «45 h» and «5 h extra» for the two lines of a week in a row: all the hours worked, and apart the overtime and what was
 * worked on a rest day, which is neither (criterio 2.9).
 */
export function hoursSplit(
    ordinary: number,
    overtime: number,
    restDay = 0,
): { total: string; extra: string | null } {
    const worked = ordinary + overtime + restDay;

    if (worked === 0) {
        return { total: 'Sin horas', extra: null };
    }

    const apart = [
        ...(overtime === 0 ? [] : [`${duration(overtime)} extra`]),
        ...(restDay === 0 ? [] : [`${duration(restDay)} en descanso`]),
    ];

    return {
        total: duration(worked),
        extra: apart.length === 0 ? null : apart.join(' · '),
    };
}

/** The hours of the week for its bar: ordinary, extra and, when somebody worked one, rest days. */
export function weekHoursParts(hours: {
    ordinaryMinutes: number;
    overtimeMinutes: number;
    restDayMinutes: number;
}): BarPart[] {
    const part = (name: string, value: number, tone: string): BarPart => ({
        name,
        value,
        tone,
        shown: duration(value),
    });

    return [
        part('Ordinarias', hours.ordinaryMinutes, 'bg-primary'),
        part('Extra', hours.overtimeMinutes, 'bg-risk-medio'),
        ...(hours.restDayMinutes === 0
            ? []
            : [part('En descanso', hours.restDayMinutes, 'bg-chart-4')]),
    ];
}

/** How the week was answered, for its bar; whoever was away had none to answer and shows only when there is somebody. */
export function weekAnswerParts(counts: {
    confirmed: number;
    disputed: number;
    pending: number;
    away: number;
}): BarPart[] {
    const part = (name: string, value: number, tone: string): BarPart => ({
        name,
        value,
        tone,
        shown: `${value}`,
    });

    return [
        part('Confirmadas', counts.confirmed, 'bg-primary'),
        part('Objetadas', counts.disputed, 'bg-risk-alto'),
        part('Sin confirmar', counts.pending, 'bg-risk-medio'),
        ...(counts.away === 0
            ? []
            : [part('Ausentes', counts.away, 'bg-muted-foreground')]),
    ];
}

export type WeekBadge = {
    label: string;
    variant: 'success' | 'destructive' | 'warning' | 'secondary';
};

const BADGES: Record<string, WeekBadge> = {
    confirmed: { label: 'Confirmada', variant: 'success' },
    disputed: { label: 'Objetada', variant: 'destructive' },
    away: { label: 'Ausente', variant: 'secondary' },
};

/** Where a person stands with the week: silence is not conformity, and nobody answers a week still in course. */
export function weekBadge(status: string, over: boolean): WeekBadge {
    return (
        BADGES[status] ??
        (over
            ? { label: 'Sin confirmar', variant: 'warning' }
            : { label: 'En curso', variant: 'secondary' })
    );
}

/** What a person's week warns RH of: each limit broken, or else that its overtime nears the year's cap. */
export function weekNotes(person: {
    flags: string[];
    atRisk: boolean;
}): string[] {
    if (person.flags.length > 0) {
        return person.flags.map(flagLabel);
    }

    return person.atRisk ? ['Cerca del tope de horas extra'] : [];
}

/** A person's week for the ribbon, with the days they were away marked. */
export function overviewRibbon(person: {
    days: readonly { worked: number; overtime: number }[];
    absentDays: readonly number[];
}): RibbonDay[] {
    return person.days.map((day, index) => ({
        ...day,
        absent: person.absentDays.includes(index),
    }));
}

/** «Ausente 2 días»: how many days of the week the person was away with vacations or a leave; null when none. */
export function absentNote(absentDays: readonly number[]): string | null {
    if (absentDays.length === 0) {
        return null;
    }

    return `Ausente ${absentDays.length} ${absentDays.length === 1 ? 'día' : 'días'}`;
}

const SHORT_MONTHS = [
    'ene',
    'feb',
    'mar',
    'abr',
    'may',
    'jun',
    'jul',
    'ago',
    'sep',
    'oct',
    'nov',
    'dic',
];

/** «Semana del 16 al 22 de nov», «Semana del 30 de nov al 6 de dic», from its Monday (Y-m-d), read as a calendar date. */
export function weekLinkLabel(monday: string): string {
    const [year = 0, month = 1, day = 1] = monday.split('-').map(Number);
    const from = new Date(Date.UTC(year, month - 1, day));
    const to = new Date(Date.UTC(year, month - 1, day + 6));
    const name = (date: Date): string => SHORT_MONTHS[date.getUTCMonth()] ?? '';

    return from.getUTCMonth() === to.getUTCMonth()
        ? `Semana del ${from.getUTCDate()} al ${to.getUTCDate()} de ${name(to)}`
        : `Semana del ${from.getUTCDate()} de ${name(from)} al ${to.getUTCDate()} de ${name(to)}`;
}
