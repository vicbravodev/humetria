import { fromCalendarDate } from '@/lib/calendar-date';

const LIST = new Intl.ListFormat('es-MX', { type: 'conjunction' });
const DAY_MONTH = new Intl.DateTimeFormat('es-MX', {
    day: 'numeric',
    month: 'short',
});
const DAY_LONG_MONTH = new Intl.DateTimeFormat('es-MX', {
    day: 'numeric',
    month: 'long',
});

/** What waits for review in the whole company, and in which centers. */
export type SignupPending = {
    total: number;
    centers: { name: string; count: number }[];
};

/**
 * The sentence above the list of links: its figure in bold (`lead`), then where the requests wait, the busiest center
 * first as the server sends them.
 */
export function pendingSentence(pending: SignupPending): {
    lead: string;
    rest: string;
} {
    const one = pending.total === 1;
    const where = LIST.format(
        pending.centers.map(({ name, count }) => `${count} de ${name}`),
    );

    return {
        lead: `${pending.total} ${one ? 'solicitud' : 'solicitudes'}`,
        rest: `${one ? 'espera' : 'esperan'} tu revisión: ${where}.`,
    };
}

/** The two lines of a link's column «Solicitudes»: what waits, then what was approved. */
export function requestsLine({
    pending,
    approved,
}: {
    pending: number;
    approved: number;
}): { pending: string; approved: string } {
    return {
        pending: pending === 0 ? 'Nada por revisar' : `${pending} por revisar`,
        approved: `${approved} ${approved === 1 ? 'aprobada' : 'aprobadas'}`,
    };
}

/** "19 dic": the last day of a link, as the list shows it. A text that is not a calendar date comes back as it was. */
export function expiresOn(day: string): string {
    const date = fromCalendarDate(day);

    return date === undefined ? day : DAY_MONTH.format(date).replace('.', '');
}

/** "14 días, hasta el 26 de diciembre": how long a link made today lasts. */
export function validUntil(days: number, today: Date = new Date()): string {
    const last = new Date(today);
    last.setDate(last.getDate() + days);

    return `${days} días, hasta el ${DAY_LONG_MONTH.format(last)}`;
}
