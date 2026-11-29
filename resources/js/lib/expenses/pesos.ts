import { centsOf, mxnText, mxnWithCode } from '@/lib/mxn';

/** An amount of the form as a table cell reads it: «$1,500.50». */
export function pesosText(raw: string): string {
    const cents = centsOf(raw);

    return cents === null ? `$${raw}` : mxnText(cents);
}

/** An amount of the form as a loose figure reads it: «$1,500.50 MXN». */
export function pesosWithCode(raw: string): string {
    const cents = centsOf(raw);

    return cents === null ? `$${raw} MXN` : mxnWithCode(cents);
}
