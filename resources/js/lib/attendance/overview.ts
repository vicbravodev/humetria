import type { RibbonDay } from '@/lib/attendance/week-ribbon';
import { duration } from '@/lib/attendance/week-text';
import type { OverviewPerson } from '@/types';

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

/** The hours of a person's row: of a week under way with nothing marked yet, that, not «Sin horas». */
export function rowHours(
    person: {
        ordinaryMinutes: number;
        overtimeMinutes: number;
        restDayMinutes: number;
    },
    over: boolean,
): ReturnType<typeof hoursSplit> {
    const { ordinaryMinutes, overtimeMinutes, restDayMinutes } = person;

    return !over && ordinaryMinutes + overtimeMinutes + restDayMinutes === 0
        ? { total: '—', extra: 'Sin marcas esta semana' }
        : hoursSplit(ordinaryMinutes, overtimeMinutes, restDayMinutes);
}

/** The search of a person in Horarios: among the unscheduled, unless theirs is already there to start. */
export function scheduleSearch(person: {
    name: string;
    scheduleStartsOn: string | null;
}): { q: string; status?: 'unscheduled' } {
    return person.scheduleStartsOn === null
        ? { q: person.name, status: 'unscheduled' }
        : { q: person.name };
}

export type WeekBadge = {
    label: string;
    variant: 'success' | 'destructive' | 'warning' | 'secondary';
};

const BADGES: Record<string, WeekBadge> = {
    confirmed: { label: 'Confirmada', variant: 'success' },
    disputed: { label: 'Objetada', variant: 'destructive' },
    away: { label: 'Ausente', variant: 'secondary' },
    no_marks: { label: 'Sin marcas', variant: 'secondary' },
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

/**
 * «Pasó tu tope de 6 h»: the internal weekly cap of the person's base center their week went past (criterio 2.3); null under
 * it or with none. Not a legal limit: it is said apart from them, in a quieter tone.
 */
export function internalCapNote(hours: number | null): string | null {
    return hours === null ? null : `Pasó tu tope de ${hours} h`;
}

/** Whether a person's week has nothing to tell RH: no notice, no internal cap passed, no day away, no dispute. */
export function quietWeek(
    person: Pick<
        OverviewPerson,
        | 'flags'
        | 'atRisk'
        | 'hasSchedule'
        | 'scheduleStartsOn'
        | 'absentDays'
        | 'dispute'
        | 'overInternalCap'
    >,
): boolean {
    return (
        person.hasSchedule &&
        person.scheduleStartsOn === null &&
        weekNotes(person).length === 0 &&
        person.overInternalCap === null &&
        person.absentDays.length === 0 &&
        person.dispute === null
    );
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
