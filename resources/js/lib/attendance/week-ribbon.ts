import { duration } from '@/lib/attendance/week-text';

/**
 * The «cinta de la semana»: seven bars, Monday to Sunday, one per day, whose top is 12 h (the legal day maximum). Feed
 * `ribbonBars` the minutes of each day and render them with `<WeekRibbon>` (components/humetria/week-ribbon.tsx).
 */

/** What a bar's top stands for, in minutes. */
export const RIBBON_CAP_MINUTES = 12 * 60;

/** One day: all the minutes worked and, of them, the overtime; `absent` when the person was away with vacations or a leave. */
export type RibbonDay = { worked: number; overtime: number; absent?: boolean };

/** One bar: its ordinary and overtime parts as a percentage of the cap, and whether the day passed 12 h. */
export type RibbonBar = {
    empty: boolean;
    ordinary: number;
    overtime: number;
    over: boolean;
};

const DAYS = [
    'lunes',
    'martes',
    'miércoles',
    'jueves',
    'viernes',
    'sábado',
    'domingo',
];

/** The initial of each day, Monday first: what goes under a bar when the ribbon is read at a glance. */
export const RIBBON_INITIALS = ['L', 'M', 'M', 'J', 'V', 'S', 'D'] as const;

const percent = (minutes: number): number =>
    Math.min(100, (minutes / RIBBON_CAP_MINUTES) * 100);

/** Seven bars for the days given (missing ones are empty days). */
export function ribbonBars(days: readonly RibbonDay[]): RibbonBar[] {
    return DAYS.map((_, index) => {
        const { worked, overtime } = days[index] ?? { worked: 0, overtime: 0 };
        const ordinary = Math.min(
            RIBBON_CAP_MINUTES,
            Math.max(0, worked - overtime),
        );

        return {
            empty: worked === 0,
            ordinary: percent(ordinary),
            overtime: Math.min(percent(overtime), 100 - percent(ordinary)),
            over: worked > RIBBON_CAP_MINUTES,
        };
    });
}

/** Which of the seven days are drawn as away: vacations or a leave and no hours (a day worked draws its hours). */
export function ribbonAway(days: readonly RibbonDay[]): boolean[] {
    return DAYS.map(
        (_, index) =>
            days[index]?.absent === true && (days[index]?.worked ?? 0) === 0,
    );
}

/** What a screen reader says of the ribbon: «Horas por día: lunes 8 h, martes sin horas, miércoles ausente, …». */
export function ribbonLabel(days: readonly RibbonDay[]): string {
    const each = DAYS.map((name, index) => {
        const worked = days[index]?.worked ?? 0;
        const empty = days[index]?.absent === true ? 'ausente' : 'sin horas';

        return `${name} ${worked === 0 ? empty : duration(worked)}`;
    });

    return `Horas por día: ${each.join(', ')}`;
}

const capitalized = (name: string): string =>
    name.charAt(0).toUpperCase() + name.slice(1);

function tipOf(
    day: RibbonDay,
    verb: 'trabajadas' | 'pactadas',
    anyDay: boolean,
): string {
    if (day.worked === 0) {
        if (day.absent === true) {
            return 'ausencia aprobada (vacaciones o permiso)';
        }

        if (verb === 'pactadas') {
            return anyDay ? 'día de descanso' : 'sin horario pactado';
        }

        return 'sin horas';
    }

    const total = `${duration(day.worked)} ${verb}`;

    if (day.overtime === 0) {
        return total;
    }

    const past = day.worked > RIBBON_CAP_MINUTES ? ', más de 12 h' : '';

    return `${total} (${duration(day.worked - day.overtime)} ordinarias + ${duration(day.overtime)} extra${past})`;
}

/** What each of the seven bars says on hover and on focus: «Miércoles · 8 h 23 min trabajadas (…)». */
export function ribbonTips(
    days: readonly RibbonDay[],
    verb: 'trabajadas' | 'pactadas' = 'trabajadas',
): string[] {
    return DAYS.map((name, index) => {
        const day = days[index] ?? { worked: 0, overtime: 0 };

        return `${capitalized(name)} · ${tipOf(
            day,
            verb,
            days.some((d) => d.worked > 0),
        )}`;
    });
}
