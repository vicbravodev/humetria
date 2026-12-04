import { markName } from '@/lib/attendance/next-step';
import { rejectionText } from '@/lib/attendance/offline-marks';
import { duration } from '@/lib/attendance/week-text';
import type { CorrectionSupport } from '@/types';

/** A line of «Qué la respalda», with what its icon stands for. */
export type SupportFact = {
    kind: 'schedule' | 'pattern' | 'phone' | 'history' | 'clock';
    text: string;
};

const WEEKDAYS = [
    'domingos',
    'lunes',
    'martes',
    'miércoles',
    'jueves',
    'viernes',
    'sábados',
];

const VERBS: Record<string, string> = {
    start: 'entró',
    break_start: 'salió a comer',
    break_end: 'regresó de comer',
    end: 'salió',
};

const month = (value: string): string =>
    new Intl.DateTimeFormat('es-MX', { month: 'long', timeZone: 'UTC' }).format(
        new Date(`${value}-01T12:00:00Z`),
    );

function scheduleText(schedule: CorrectionSupport['schedule']): string | null {
    if (schedule === null) {
        return null;
    }

    if (schedule.minutes === 0) {
        return 'Ese día descansa según su horario.';
    }

    return schedule.start === null
        ? `Su horario ese día: ${duration(schedule.minutes)}, sin hora de entrada.`
        : `Su horario ese día: entra a las ${schedule.start}, ${duration(schedule.minutes)}.`;
}

function patternText(
    pattern: CorrectionSupport['pattern'],
    type: string,
    date: string,
): string {
    const weekday = WEEKDAYS[new Date(`${date}T12:00:00Z`).getUTCDay()] ?? '';
    const last = `últimos ${pattern.weeks} ${weekday}`;

    if (pattern.earliest === null || pattern.latest === null) {
        return `Los ${last} no hay marcas de ${markName(type).toLowerCase()} en su registro.`;
    }

    const when =
        pattern.earliest === pattern.latest
            ? `a las ${pattern.earliest}`
            : `entre las ${pattern.earliest} y las ${pattern.latest}`;
    const who =
        pattern.days === pattern.weeks
            ? `Los ${last}`
            : `${pattern.days} de los ${last}`;

    return `${who} ${VERBS[type] ?? 'marcó'} ${when}.`;
}

function previousText(
    previous: CorrectionSupport['previous'],
    type: string,
): string {
    const inMonth = `en ${month(previous.month)}`;

    if (previous.total === 0) {
        return `Es su primera solicitud ${inMonth}.`;
    }

    const asked =
        previous.total === 1 ? '1 solicitud' : `${previous.total} solicitudes`;
    const same =
        previous.sameType === 0 ? 'ninguna' : String(previous.sameType);

    return `Antes de esta pidió ${asked} ${inMonth}, ${same} de ${markName(type).toLowerCase()}.`;
}

function lagText(hours: number): string {
    if (hours === 0) {
        return 'La pidió en menos de una hora.';
    }

    return hours === 1
        ? 'La pidió 1 hora después.'
        : `La pidió ${hours} horas después.`;
}

/**
 * «Qué la respalda» in words (board Corrección): the person's schedule that day, what they did the same weekday the last 4
 * weeks, each delivery of their phone that day that was not accepted, the requests they asked before and how long after
 * they asked. Facts without judgement: RH weighs them.
 */
export function supportFacts(
    support: CorrectionSupport,
    type: string,
    date: string,
): SupportFact[] {
    const facts: SupportFact[] = [];
    const schedule = scheduleText(support.schedule);

    if (schedule !== null) {
        facts.push({ kind: 'schedule', text: schedule });
    }

    facts.push({
        kind: 'pattern',
        text: patternText(support.pattern, type, date),
    });

    for (const delivery of support.notAccepted) {
        const why = rejectionText(delivery.reason);

        facts.push({
            kind: 'phone',
            text: `Ese día su teléfono intentó entregar una ${markName(delivery.type).toLowerCase()} de las ${delivery.time} y no se aceptó: ${why.charAt(0).toLowerCase()}${why.slice(1)}.`,
        });
    }

    facts.push({ kind: 'history', text: previousText(support.previous, type) });
    facts.push({ kind: 'clock', text: lagText(support.askedAfterHours) });

    return facts;
}
