import { describeDate } from '@/lib/calendar-date';
import type { CurpDue } from '@/types';

/**
 * Why the file asks for the CURP: the record handed to the authority names each person by it (Disposiciones de la STPS,
 * Cuarta III), since the day the company's size puts on it (Transitorio Segundo); a company of up to ten has no day.
 */
export function curpHint(due: CurpDue | null): string {
    const since =
        due === null ? '' : ` desde el ${describeDate(due.day) ?? due.day}`;

    return `El registro de jornada que entregas a la autoridad la pide (Disposición Cuarta, fr. III)${since}.`;
}

/** A CURP on file as it is shown: dots for its first 14 characters and the last four, to recognize it. */
export function maskedCurp(tail: string): string {
    return `${'•'.repeat(14)}${tail}`;
}

const RECORD_ASKS =
    'El registro de jornada que entregas a la autoridad la pide para cada persona (Disposición Cuarta, fr. III)';

/** Why the record asks for the CURP and by when: the day and the days left, the day once it came, or nothing without one. */
function curpWhy(due: CurpDue | null): string {
    if (due === null) {
        return `${RECORD_ASKS}.`;
    }

    const date = describeDate(due.day) ?? due.day;

    if (due.daysLeft === 0) {
        return `${RECORD_ASKS} desde el ${date}.`;
    }

    const left =
        due.daysLeft === 1 ? 'queda 1 día' : `quedan ${due.daysLeft} días`;

    return `${RECORD_ASKS}; tu empresa debe tenerlo completo antes del ${date} · ${left}.`;
}

/** The notice above the list while active people lack a CURP: the fact, why and by when, and the way to see them. */
export function withoutCurpText(
    n: number,
    due: CurpDue | null,
): { fact: string; why: string; action: string } {
    return {
        fact:
            n === 1
                ? 'A 1 persona le falta la CURP.'
                : `A ${n} personas les falta la CURP.`,
        why: curpWhy(due),
        action: n === 1 ? 'Ver quién es' : `Ver a las ${n}`,
    };
}
