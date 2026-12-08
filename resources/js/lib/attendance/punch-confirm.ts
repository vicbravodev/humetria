import type { MarkType } from '@/lib/attendance/next-step';
import { duration } from '@/lib/attendance/week-text';

/** The minutes the page gives the person of the session: worked so far, and those of the schedule (null with none). */
export type DayMinutes = {
    workedMinutes?: number;
    scheduledMinutes?: number | null;
};

const RH = 'Si vuelve a entrar hoy, Recursos Humanos lo revisará.';

/** «3 h 10 min de 8 h», or «45 min» with no schedule; null for a phone that only knows the name. */
function done(minutes: DayMinutes | null): string | null {
    const worked = minutes?.workedMinutes;
    const scheduled = minutes?.scheduledMinutes ?? null;

    if (worked === undefined) {
        return null;
    }

    return scheduled === null
        ? duration(worked)
        : `${duration(worked)} de ${duration(scheduled)}`;
}

/**
 * What the sheet asks before a step taken early (spec 4, boards 2 and 3): the end, the end from the meal (`onBreak`) or another
 * break, how much of the day is done, and the words of the button that confirms; a phone that only knows the name is told no hours.
 */
export function confirmText(
    type: MarkType,
    minutes: DayMinutes | null,
    onBreak = false,
): { title: string; text: string; yes: string } {
    const lleva = done(minutes);

    if (type === 'break_start') {
        return {
            title: '¿Tomar otra pausa?',
            text:
                lleva === null
                    ? 'Todavía no completa su jornada.'
                    : `Lleva ${lleva}.`,
            yes: 'Sí, tomar otra pausa',
        };
    }

    if (onBreak) {
        return {
            title: '¿Terminar su jornada?',
            text: `Está en su comida${lleva === null ? '' : ` y lleva ${lleva}`}. Si va a regresar, toque «No, volver».`,
            yes: 'Sí, terminar mi jornada',
        };
    }

    return {
        title: '¿Terminar su jornada?',
        text: `${lleva === null ? 'Todavía no completa su jornada.' : `Lleva ${lleva}.`} ${RH}`,
        yes: 'Sí, marcar salida',
    };
}
