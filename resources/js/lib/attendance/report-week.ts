import {
    trackDay,
    trackWindow,
    type TrackDay,
    type TrackMarkKind,
} from '@/lib/attendance/day-track';
import { markName } from '@/lib/attendance/next-step';
import { dayHours } from '@/lib/attendance/report';
import {
    answerOf,
    isWarning,
    personRibbon,
} from '@/lib/attendance/report-person';
import type { RibbonDay } from '@/lib/attendance/week-ribbon';
import { dayTitle } from '@/lib/attendance/week-text';
import type { ReportDay } from '@/types';

const DAY_MS = 86_400_000;
const DAY_MINUTES = 24 * 60;
const TWELVE_HOURS = 12 * 60;

/** A week of a person in the report: Monday to Sunday, its days, the answer to it and its ribbon. */
export type ReportWeek = {
    start: string;
    end: string;
    days: ReportDay[];
    answer: ReportDay['confirmation'];
    ribbon: RibbonDay[];
};

const shift = (date: string, days: number): string =>
    new Date(Date.parse(`${date}T00:00:00Z`) + days * DAY_MS)
        .toISOString()
        .slice(0, 10);

const mondayOf = (date: string): string =>
    shift(date, -((new Date(`${date}T00:00:00Z`).getUTCDay() + 6) % 7));

/** The person's days by their week, Monday to Sunday: where the answer lives, so it is said once per week, never per day. */
export function reportWeeks(days: readonly ReportDay[]): ReportWeek[] {
    const byMonday = new Map<string, ReportDay[]>();

    for (const day of days) {
        const monday = mondayOf(day.date);
        byMonday.set(monday, [...(byMonday.get(monday) ?? []), day]);
    }

    return [...byMonday.entries()].map(([start, weekDays]) => ({
        start,
        end: shift(start, 6),
        days: weekDays,
        answer: answerOf(weekDays),
        ribbon: personRibbon(weekDays) ?? [],
    }));
}

/** «23 de noviembre». */
const dayOfMonth = (date: string): string =>
    dayTitle(date).split(' ').slice(1).join(' ');

/** «Lun 23»: a day in its row, beside the others of its week. */
export function shortDay(date: string): string {
    const [weekday = '', day = ''] = dayTitle(date).split(' ');

    return `${weekday.slice(0, 3)} ${day}`;
}

/**
 * The columns of a day of the report: day, start – end, la línea del día (wide screens only), hours, evidence and its menu.
 * From 1536 px the start and end of a night («22:00 – 06:00 (día siguiente)») have room for one line.
 */
export const DAY_GRID =
    'lg:grid-cols-[6rem_8.5rem_minmax(0,1fr)_8rem_2.75rem] xl:grid-cols-[6rem_8.5rem_minmax(0,1fr)_9rem_8rem_2.75rem] 2xl:grid-cols-[6rem_13.5rem_minmax(0,1fr)_9rem_8rem_2.75rem]';

/** «Semana del 23 al 29 de noviembre», or with both months when it crosses one. */
export function weekCaption(start: string, end: string): string {
    const from =
        start.slice(5, 7) === end.slice(5, 7)
            ? String(Number(start.slice(8)))
            : dayOfMonth(start);

    return `Semana del ${from} al ${dayOfMonth(end)}`;
}

/** The week's hours as criterio 2.9 splits them: «16 h · 2 h doble · 30 min triple · 4 h en descanso». */
export function weekHours(days: readonly ReportDay[]): string {
    const sum = (pick: (day: ReportDay) => number) =>
        days.reduce((total, day) => total + pick(day), 0);

    return dayHours({
        ordinaryMinutes: sum((day) => day.ordinaryMinutes),
        doubleMinutes: sum((day) => day.doubleMinutes),
        tripleMinutes: sum((day) => day.tripleMinutes),
        restDayMinutes: sum((day) => day.restDayMinutes),
    });
}

/** Which weeks start open: the first, and every one with a day RH should act on. */
export function openWeeks(weeks: readonly ReportWeek[]): string[] {
    return weeks
        .filter(
            (week, index) =>
                index === 0 ||
                week.days.some((day) => day.flags.some(isWarning)),
        )
        .map((week) => week.start);
}

/** «UTC−06:00» of «UTC−06:00 · America/Mexico_City»: the zone each time of the day is in. */
export function dayZone(timezone: string | undefined): string | null {
    const offset = (timezone ?? '').split(' · ')[0] ?? '';

    return offset === '' ? null : offset;
}

const minutesOf = (time: string): number => {
    const [hours = 0, minutes = 0] = time.split(':').map(Number);

    return hours * 60 + minutes;
};

/**
 * A day of the report as la línea del día: its marks in minutes from its own midnight (the next day past 1440), its
 * overtime (double and triple) at the end, serious past twelve hours, and running only while it is «En curso». Each mark is
 * drawn as it was taken, as on the printed sheet: online solid, without a connection hollow, corrected by RH a diamond.
 */
export function reportTrack(day: ReportDay): TrackDay {
    return {
        marks: (day.marks ?? []).map((mark) => ({
            at:
                minutesOf(mark.time) +
                (mark.date === day.date ? 0 : DAY_MINUTES),
            kind: mark.kind ?? 'online',
            label:
                mark.visit === undefined
                    ? markName(mark.type)
                    : `${markName(mark.type)} de visita en ${mark.visit}`,
            type: mark.type,
        })),
        scheduledStart: null,
        tolerance: 0,
        overtimeMinutes: day.doubleMinutes + day.tripleMinutes,
        overTwelve: day.workedMinutes > TWELVE_HOURS,
        open: day.flags.includes('En curso') ? 'running' : null,
    };
}

export type LegendItem =
    | 'worked'
    | 'overtime'
    | 'pause'
    | 'open'
    | 'mark'
    | 'offline'
    | 'correction';

const ORDER: LegendItem[] = [
    'worked',
    'overtime',
    'pause',
    'open',
    'mark',
    'offline',
    'correction',
];

/** The item of the guide that explains a point by its shape: the solid one (online) is «mark». */
const POINT: Record<TrackMarkKind, LegendItem> = {
    online: 'mark',
    offline: 'offline',
    correction: 'correction',
    asked: 'mark',
};

/** What the guide to la línea del día explains: only the parts its rows show. */
export function legendItems(days: readonly TrackDay[]): LegendItem[] {
    const window = trackWindow(days);
    const shown = new Set<string>(
        days.flatMap((day) => {
            const layout = trackDay(day, window);

            return [
                ...layout.segments.map((segment) => segment.kind),
                ...layout.marks.map((mark) => POINT[mark.kind]),
            ];
        }),
    );

    return ORDER.filter((item) => shown.has(item));
}
