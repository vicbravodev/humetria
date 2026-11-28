import { mxnText, mxnWithCode } from '@/lib/mxn';

/** The cents of an amount the server sends as the form shows it («1500.50», «-4200.50»); null when it is not one. */
function centsOf(raw: string): number | null {
    const match = /^(-?)(\d+)(?:\.(\d{1,2}))?$/.exec(raw);

    if (match === null) {
        return null;
    }

    const [, sign = '', whole = '', cents = ''] = match;
    const absolute = Number(whole) * 100 + Number(cents.padEnd(2, '0'));

    return sign === '-' ? -absolute : absolute;
}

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
