const MXN = new Intl.NumberFormat('es-MX', {
    style: 'currency',
    currency: 'MXN',
});

/**
 * «$7,968.28» for 796,828 cents: the one way the app writes money in a table cell, whose column header says «(MXN)».
 * Always two decimals; a negative amount is «-$1,234.50» (docs/design-system/design-system.md, «Montos»).
 */
export function mxnText(cents: number): string {
    // `|| 0` turns a negative zero into zero: Intl would write «-$0.00».
    return MXN.format(cents / 100 || 0);
}

/** «$12,840.00 MXN», with a non-breaking space: a total, a card, a notice, a toast, running text. */
export function mxnWithCode(cents: number): string {
    return `${mxnText(cents)} MXN`;
}

/** An amount the server already wrote («$4,900.00») as a loose figure: «$4,900.00 MXN»; a dash when there is none. */
export function withMxnCode(text: string | null): string {
    return text === null ? '—' : `${text} MXN`;
}

/** «$500.00 MXN al mes» for «$500.00 al mes»: the code after each amount of a text the server wrote for a table, to show it loose. */
export function withMxnAfterAmounts(text: string): string {
    return text.replace(/-?\$[\d,]+\.\d{2}/g, (amount) => `${amount}\u00A0MXN`);
}

/** The whole cents of an amount as typed or as the server sends it («1500.50», «-4200.5»), read digit by digit, never through a float; null when it is not one. */
export function centsOf(raw: string): number | null {
    const match = /^(-?)(\d+)(?:\.(\d{1,2}))?$/.exec(raw.trim());

    if (match === null) {
        return null;
    }

    const [, sign = '', whole = '', cents = ''] = match;
    const absolute = Number(whole) * 100 + Number(cents.padEnd(2, '0'));

    return sign === '-' ? -absolute : absolute;
}
