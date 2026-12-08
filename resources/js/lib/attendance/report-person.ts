import { hoursSplit } from '@/lib/attendance/overview';
import type { RibbonDay } from '@/lib/attendance/week-ribbon';
import type { ReportDay, ReportPreset } from '@/types';

const DAY_MS = 86_400_000;

/** A local date as a UTC midnight: whole days, whatever the machine's zone. */
const midnight = (date: string): number => Date.parse(`${date}T00:00:00Z`);

/** 0 for Monday to 6 for Sunday. */
const weekday = (date: string): number =>
    (new Date(midnight(date)).getUTCDay() + 6) % 7;

const overtimeOf = (day: ReportDay): number =>
    day.doubleMinutes + day.tripleMinutes;

/**
 * The «cinta de la semana» of a person's days: one bar per weekday, Monday first. Only a person whose days all fall in one
 * Monday to Sunday has one: across weeks the same bar would stand for several days.
 */
export function personRibbon(days: readonly ReportDay[]): RibbonDay[] | null {
    const first = days[0];

    if (first === undefined) {
        return null;
    }

    const weekStart = midnight(first.date) - weekday(first.date) * DAY_MS;
    const sameWeek = days.every(
        ({ date }) => midnight(date) - weekday(date) * DAY_MS === weekStart,
    );

    if (!sameWeek) {
        return null;
    }

    return Array.from({ length: 7 }, (_, index) => {
        const match = days.find(({ date }) => weekday(date) === index);

        if (match === undefined) {
            return { worked: 0, overtime: 0 };
        }

        const hours = {
            worked: match.workedMinutes,
            overtime: overtimeOf(match),
        };

        return (match.absence ?? null) !== null && match.workedMinutes === 0
            ? { ...hours, absent: true }
            : hours;
    });
}

/** A day of vacations or a leave with nothing marked nor corrected in it: only why the person did not mark (criterio 6.1). */
export const onlyAway = (day: ReportDay): boolean =>
    (day.absence ?? null) !== null &&
    (day.marks ?? []).length === 0 &&
    day.corrections.length === 0;

const days = (count: number): string =>
    `${count} ${count === 1 ? 'día' : 'días'}`;

/** «3 días · 2 de vacaciones · 1 de permiso»: the days with a record, and apart the days away with nothing marked. */
export function personDays(all: readonly ReportDay[]): string {
    const worked = all.filter((day) => !onlyAway(day)).length;
    const away = (absence: string, words: string) => ({
        count: all.filter((day) => onlyAway(day) && day.absence === absence)
            .length,
        words,
    });
    const parts: string[] = worked > 0 ? [days(worked)] : [];

    for (const { count, words } of [
        away('vacation', 'de vacaciones'),
        away('leave', 'de permiso'),
    ]) {
        if (count > 0) {
            parts.push(`${parts.length === 0 ? days(count) : count} ${words}`);
        }
    }

    return parts.length === 0 ? days(0) : parts.join(' · ');
}

/** «45 h» and, apart, «5 h extra» of all the person's days; «Sin horas» when none was worked. */
export function personHours(days: readonly ReportDay[]): {
    total: string;
    extra: string | null;
} {
    const worked = days.reduce((sum, day) => sum + day.workedMinutes, 0);
    const overtime = days.reduce((sum, day) => sum + overtimeOf(day), 0);
    const restDay = days.reduce((sum, day) => sum + day.restDayMinutes, 0);

    return hoursSplit(worked - overtime - restDay, overtime, restDay);
}

const IN_PROGRESS = 'En curso';

/** A day marked in a field center: its mode, not a warning. */
const FIELD = 'Marcó en campo';

/** A day with a mark taken at a center enabled for the person, with the center's name after it: it informs. */
const VISIT = 'De visita en ';

/** A day with a mark made without a connection (with who signed it after), and one RH verified: they inform. */
const OFFLINE = 'Marcó sin conexión';
const VERIFIED = 'Marca sin conexión verificada por RH';

/** A day with a start after a day closed with its end (criterio 5.2): it informs. */
const RETURNED = 'Regresó a trabajar';

/**
 * A flag RH should act on: «En curso» (today's day, not over yet), «Marcó en campo», «De visita en …», «Regresó a trabajar»,
 * a mark made without a connection and one RH verified only inform; one that still waits for RH's review is a warning.
 */
export const isWarning = (flag: string): boolean =>
    flag !== IN_PROGRESS &&
    flag !== FIELD &&
    flag !== RETURNED &&
    flag !== VERIFIED &&
    !flag.startsWith(OFFLINE) &&
    !flag.startsWith(VISIT);

/** What an inspector should notice about the person: each distinct warning of their days, in the order they appear. */
export function personNotices(days: readonly ReportDay[]): string[] {
    return [...new Set(days.flatMap((day) => day.flags))].filter(isWarning);
}

/** Whether one of the person's days is still going. */
export const hasDayInProgress = (days: readonly ReportDay[]): boolean =>
    days.some((day) => day.flags.includes(IN_PROGRESS));

const WORST: ReportDay['confirmation'][] = [
    'objetada',
    'sin confirmar',
    'confirmado',
];

/**
 * The answer that weighs most across the person's weeks: an objection, then silence (it is no conformity), then a yes; none
 * for whoever was only away, in weeks nobody had to answer.
 */
export function answerOf(
    days: readonly ReportDay[],
): ReportDay['confirmation'] {
    return (
        WORST.find((answer) =>
            days.some((day) => day.confirmation === answer),
        ) ?? (days.length === 0 ? 'sin confirmar' : '')
    );
}

/** Which usual period the dates are, or `other`. */
export function matchPreset(
    presets: readonly ReportPreset[],
    from: string,
    to: string,
): ReportPreset['key'] | 'other' {
    return (
        presets.find((preset) => preset.from === from && preset.to === to)
            ?.key ?? 'other'
    );
}
