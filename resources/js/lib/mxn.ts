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
