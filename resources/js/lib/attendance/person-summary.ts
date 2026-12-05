/**
 * What RH's page of one person sums up: what is left to resolve in the week, what each of their last weeks still has,
 * and the agreed schedule beside what the person did on average.
 */

import type { WeekRequest } from '@/lib/attendance/correction';
import { clock } from '@/lib/attendance/day-track';
import { dayMonth } from '@/lib/attendance/week-fold';
import { dayTitle, duration } from '@/lib/attendance/week-text';
import type { PersonDay, PersonSchedule, PersonWeekLine } from '@/types';

const plural = (count: number, one: string, many: string): string =>
    `${count} ${count === 1 ? one : many}`;

const missingText = (days: readonly PersonDay[]): string | null => {
    const missing = days.filter((day) => day.missingEnd);
    const first = missing[0];

    if (first === undefined) {
        return null;
    }

    return missing.length === 1
        ? `Falta la salida del ${(dayTitle(first.date).split(' ')[0] ?? '').toLowerCase()}`
        : `Faltan ${missing.length} salidas`;
};

/** What the week still asks of RH: the days with no end, the marks made without a connection to verify, the requests waiting. */
export function weekToResolve(
    days: readonly PersonDay[],
    requests: readonly WeekRequest[],
): { count: number; note: string } {
    const missing = days.filter((day) => day.missingEnd).length;
    const toVerify = days
        .flatMap((day) => day.marks)
        .filter((mark) => mark.offline && mark.review === 'pending').length;
    const asked = requests.filter(
        (request) => request.status === 'pending',
    ).length;
    const parts = [
        missingText(days),
        toVerify === 0
            ? null
            : `${plural(toVerify, 'marca', 'marcas')} sin conexión por verificar`,
        asked === 0
            ? null
            : plural(
                  asked,
                  'solicitud de corrección',
                  'solicitudes de corrección',
              ),
    ].filter((part) => part !== null);

    return {
        count: missing + toVerify + asked,
        note: parts.length === 0 ? 'Nada por resolver' : parts.join(' · '),
    };
}

/** Whether a week of the list holds something RH can act on; days left uncovered with no marks are only said. */
export const lineWarns = (
    line: Pick<PersonWeekLine, 'missingEnds' | 'toVerify'>,
): boolean => line.missingEnds + line.toVerify > 0;

/** «Falta 1 salida · 3 por verificar», the days left uncovered of a week with no marks, or a dash for nothing left. */
export function lineTodo(
    line: Pick<PersonWeekLine, 'missingEnds' | 'toVerify'> & {
        uncoveredDays?: number;
    },
): string {
    const uncovered = line.uncoveredDays ?? 0;
    const parts = [
        uncovered === 0
            ? null
            : `${plural(uncovered, 'día laborable', 'días laborables')} sin cubrir (había horario)`,
        line.missingEnds === 0
            ? null
            : `${line.missingEnds === 1 ? 'Falta' : 'Faltan'} ${plural(line.missingEnds, 'salida', 'salidas')}`,
        line.toVerify === 0 ? null : `${line.toVerify} por verificar`,
    ].filter((part) => part !== null);

    return parts.length === 0 ? '—' : parts.join(' · ');
}

const WEEKDAYS = [
    'Lunes',
    'Martes',
    'Miércoles',
    'Jueves',
    'Viernes',
    'Sábado',
    'Domingo',
];

/** Past this difference between the agreed start and the real one, the schedule is no longer what happens. */
const DRIFT_MINUTES = 30;

/** Without a schedule the person is held to 8 h a day with Sunday off (art. 69). */
const UNSCHEDULED = WEEKDAYS.map((_, index) => ({
    minutes: index === 6 ? 0 : 480,
    start: null,
}));

const plannedText = (
    agreed: { minutes: number; start: number | null },
    suffix: string,
): string => {
    if (agreed.minutes === 0) {
        return `Descanso${suffix}`;
    }

    return agreed.start === null
        ? `${duration(agreed.minutes)}${suffix}`
        : `Entra ${clock(agreed.start)} · ${duration(agreed.minutes)}${suffix}`;
};

/** Each weekday, Monday first: what was agreed, what the person did on average, and whether they drifted apart. */
export function scheduleRows(schedule: PersonSchedule): {
    day: string;
    planned: string;
    real: string;
    days: number;
    drift: boolean;
}[] {
    const agreed = schedule.days ?? UNSCHEDULED;
    const suffix = schedule.days === null ? ' (sin horario)' : '';

    return WEEKDAYS.map((day, index) => {
        const plan = agreed[index] ?? { minutes: 0, start: null };
        const real = schedule.real[index] ?? {
            start: null,
            end: null,
            days: 0,
        };

        return {
            day,
            planned: plannedText(plan, suffix),
            real:
                real.start === null || real.end === null
                    ? '—'
                    : `${clock(real.start)} – ${clock(real.end)}`,
            days: real.days,
            drift:
                plan.start !== null &&
                plan.minutes > 0 &&
                real.start !== null &&
                Math.abs(real.start - plan.start) > DRIFT_MINUTES,
        };
    });
}

/** Of a week before the person's first schedule, when one is already there. */
export const startsText = (date: string): string =>
    `Su horario empieza el ${dayMonth(date)}`;

/** The way to the person's schedule: to fix one only when they have none at all. */
export function scheduleAction(
    schedule: Pick<PersonSchedule, 'days' | 'startsOn'>,
    canManage: boolean,
): string {
    if (!canManage) {
        return 'Ver en Horarios';
    }

    if (schedule.startsOn !== null) {
        return 'Ver horario';
    }

    return schedule.days === null ? 'Fijar horario' : 'Cambiar horario';
}

/** Since when the agreed schedule applies (none said for one since always), and whether it is remote. */
export function scheduleCaption(
    schedule: Pick<
        PersonSchedule,
        'days' | 'validFrom' | 'remote' | 'startsOn'
    >,
): string {
    if (schedule.days === null) {
        return schedule.startsOn === null
            ? 'Sin horario pactado.'
            : `${startsText(schedule.startsOn)}.`;
    }

    const since =
        schedule.validFrom === null
            ? 'Vigente desde siempre'
            : `Vigente desde el ${dayTitle(schedule.validFrom).toLowerCase()}`;

    return `${since}${schedule.remote ? ', a distancia' : ''}.`;
}
