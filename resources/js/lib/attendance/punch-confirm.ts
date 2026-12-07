import type { MarkType } from '@/lib/attendance/next-step';
import { duration } from '@/lib/attendance/week-text';

/** The minutes the page gives the person of the session: worked so far, and those of the schedule (null with none). */
export type DayMinutes = {
    workedMinutes?: number;
    scheduledMinutes?: number | null;
};

/**
 * What the sheet asks before a step taken early (spec 4): the end, or another break, and how much of the day is done; a phone
 * that only knows the name is told no hours.
 */
export function confirmText(
    type: MarkType,
    minutes: DayMinutes | null,
): { title: string; text: string } {
    const title =
        type === 'break_start' ? '¿Tomar otra pausa?' : '¿Terminar su jornada?';
    const worked = minutes?.workedMinutes;
    const scheduled = minutes?.scheduledMinutes ?? null;

    if (worked === undefined) {
        return { title, text: 'Todavía no completa su jornada.' };
    }

    return {
        title,
        text:
            scheduled === null
                ? `Lleva ${duration(worked)}.`
                : `Lleva ${duration(worked)} de ${duration(scheduled)}.`,
    };
}
