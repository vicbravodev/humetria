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
