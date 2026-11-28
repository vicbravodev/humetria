const MXN = new Intl.NumberFormat('es-MX', {
    style: 'currency',
    currency: 'MXN',
});

/**
 * «$7,968.28» for 796,828 cents: the one way the app writes money in a table cell, whose column header says «(MXN)».
 * Always two decimals; a negative amount is «-$1,234.50» (docs/design-system/design-system.md, «Montos»).
 */
export function mxnText(cents: number): string {
    return MXN.format(cents / 100);
}

/** «$12,840.00 MXN», with a non-breaking space: a total, a card, a notice, a toast, running text. */
export function mxnWithCode(cents: number): string {
    return `${mxnText(cents)} MXN`;
}

/** An amount the server already wrote («$4,900.00») as a loose figure: «$4,900.00 MXN»; a dash when there is none. */
export function withMxnCode(text: string | null): string {
    return text === null ? '—' : `${text} MXN`;
}
