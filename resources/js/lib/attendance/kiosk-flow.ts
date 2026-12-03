import type { KioskMark, KioskWeek } from '@/lib/attendance/kiosk-badge';
import {
    confirmBlock,
    confirmBlockText,
    statusText,
} from '@/lib/attendance/week-text';
import { punchMessage } from '@/lib/attendance/punch';
import { weekMessage } from '@/lib/attendance/week-messages';

/**
 * The words and times of the center's tablet with a badge and a PIN (criterio 5.5), as «usted». The tablet remembers nobody:
 * each step clears itself back to the QR after a while without a touch.
 */

/** The steps of the tablet, from the QR at rest to the person's week. */
export type KioskStep =
    | 'rest'
    | 'badge'
    | 'pin'
    | 'agreement'
    | 'greeting'
    | 'marked'
    | 'week'
    | 'problem';

const IDLE: Record<KioskStep, number | null> = {
    rest: null,
    badge: 30,
    pin: 30,
    // The agreement is read whole; its ticket lasts 90 s.
    agreement: 90,
    greeting: 15,
    marked: 5,
    week: 30,
    problem: 30,
};

/**
 * Seconds without a touch before the step clears back to the QR. Whoever writes why they disagree with their week gets the life
 * of their ticket (90 s) from their last key.
 */
export function idleSeconds(step: KioskStep, writing: boolean): number | null {
    return step === 'week' && writing ? 90 : IDLE[step];
}

/** «Buenos días, Ana López.» by the hour of the center's clock: the whole name, so a person can say «No soy yo». */
export function greeting(hour: number, name: string): string {
    if (hour >= 5 && hour < 12) {
        return `Buenos días, ${name}.`;
    }

    return hour >= 12 && hour < 19
        ? `Buenas tardes, ${name}.`
        : `Buenas noches, ${name}.`;
}

const LAST: Record<string, string> = {
    start: 'Entró a las',
    break_start: 'Salió a comer a las',
    break_end: 'Regresó de comer a las',
    end: 'Salió a las',
};

/** The person's day in a line: their last mark and its time, or that there is none yet. */
export function dayLine(marks: readonly KioskMark[]): string {
    const last = marks.at(-1);

    if (last === undefined) {
        return 'Hoy aún no marca.';
    }

    return `${LAST[last.type] ?? 'Su última marca fue a las'} ${last.time}.`;
}

const TAKEN: Record<string, string> = {
    start: 'Entrada registrada',
    break_start: 'Salida a comer registrada',
    break_end: 'Regreso de comer registrado',
    end: 'Salida registrada',
};

/** «Entrada registrada · 07:58». */
export function markedTitle(type: string, time: string): string {
    return `${TAKEN[type] ?? 'Marca registrada'} · ${time}`;
}

const FLAGS: Record<string, string> = {
    visit: 'De visita: con su gafete y su PIN, en la tableta de un centro donde usted también marca.',
    away_center:
        'Fuera de su centro: con su gafete y su PIN, en la tableta de otro centro. Recursos Humanos lo verá así en su registro.',
};

/** Where the mark was taken (criterio 4.2): at the person's center, of visit, or away from it. */
export function flagText(flag: string | null): string {
    return (
        FLAGS[flag ?? ''] ??
        'Con su gafete y su PIN, en la tableta de este centro.'
    );
}

const PROBLEMS: Record<string, { title: string; text: string }> = {
    // Every badge or PIN that fails gets these words: unknown, replaced, revoked, without a PIN, locked or a wrong PIN.
    not_recognized: {
        title: 'No reconocimos ese gafete con ese PIN',
        text: 'Revise su PIN e intente de nuevo. Si es su primera vez, toque «Es mi primera vez». Si olvidó su PIN o perdió su gafete, pida ayuda a Recursos Humanos.',
    },
    mismatch: {
        title: 'Los dos PIN no son iguales',
        text: 'Elija su PIN de nuevo y repítalo igual.',
    },
    throttled: {
        title: 'Demasiados intentos',
        text: 'Espere un minuto e intente de nuevo. Si sigue igual, pida ayuda a Recursos Humanos.',
    },
    offline: {
        title: 'Esta pantalla no tiene conexión',
        text: 'Sin conexión la tableta no toma marcas. Avise a su supervisor y firme la hoja de contingencia: Recursos Humanos registra su marca como corrección y usted la ve en su semana.',
    },
    start_over: {
        title: 'Pase su gafete y su PIN otra vez',
        text: 'Por seguridad, cada paso vale un minuto y medio y ese tiempo ya pasó. Lo que haya escrito se conserva.',
    },
};

const FAILED = {
    title: 'No se pudo completar',
    text: 'Intente de nuevo. Si sigue igual, avise a Recursos Humanos.',
};

/** What the tablet says when it cannot go on, and what the person can do. */
export function kioskProblem(reason: string): { title: string; text: string } {
    return PROBLEMS[reason] ?? FAILED;
}

/** Why a mark was not taken, as Marcar says it; the screen of another center that may not take it, in its own words. */
export function markRefusal(reason: string): string {
    return reason === 'other_center'
        ? 'Esta tableta es de otro centro y las reglas de su centro no permiten marcar aquí. Marque en su centro o pida a Recursos Humanos que registre su marca.'
        : punchMessage(reason);
}

/** Why a week was not answered, as «Mi semana» says it; the days without cover go to Recursos Humanos: the tablet asks no corrections. */
export function weekRefusal(reason: string): string {
    return reason === 'uncovered_days'
        ? 'Le faltan marcas de días que le tocaba trabajar. Pida a Recursos Humanos la marca que falta o, si no trabajó, que registre su ausencia como permiso.'
        : weekMessage(reason);
}

/**
 * Why «Confirmar mi semana» is off at the tablet: the days without cover by name and who covers them, or a pointer to the reason
 * the week already says (its last day open, no marks). Null when it can be confirmed or is not waiting for an answer.
 */
export function confirmHelp(
    week: Pick<
        KioskWeek,
        'status' | 'canConfirm' | 'blocked' | 'uncoveredDays'
    >,
): string | null {
    if (week.status !== 'pending' || week.canConfirm) {
        return null;
    }

    const block = confirmBlock(week);

    return block === null
        ? 'Podrá confirmarla cuando se resuelva lo que dice arriba.'
        : `${confirmBlockText(block)}. ${weekRefusal('uncovered_days')}`;
}

/**
 * Where the week stands, in a sentence, at the tablet: as «Mi semana» says it, except the days without cover, which the person
 * covers through Recursos Humanos and not from a phone (confirmHelp names them).
 */
export function weekDetail(
    week: Pick<KioskWeek, 'status' | 'answeredAt' | 'blocked'>,
): string {
    return week.status === 'pending' && week.blocked === 'uncovered_days'
        ? 'No la puede confirmar todavía: le faltan marcas de días que le tocaba trabajar.'
        : statusText(week).detail;
}
