import { centsOf, mxnWithCode } from '@/lib/mxn';

const TENTHS = new Intl.NumberFormat('es-MX', { maximumFractionDigits: 1 });

/** "$608.50 MXN" for "608.5": an amount as the editor types it, as a loose figure. */
export function amountText(typed: string): string {
    return mxnWithCode(centsOf(typed) ?? 0);
}

/** The label and kind of field of a value in the unit of a benefit: pesos go in a field of pesos («$ … MXN»), any other unit in the label. */
export function valueField(
    label: string,
    unit: string | undefined,
): { label: string; pesos: boolean } {
    return unit === 'pesos'
        ? { label, pesos: true }
        : {
              label: unit === undefined ? label : `${label} (${unit})`,
              pesos: false,
          };
}

/** "74.6 %": a share with one decimal at most. */
export function percentText(part: number, whole: number): string {
    return `${TENTHS.format(whole === 0 ? 0 : (part / whole) * 100)} %`;
}

const TWO_DECIMALS = new Intl.NumberFormat('es-MX', {
    maximumFractionDigits: 2,
});

/** "5.82" for 582 basis points, "6" for 600: a percent with the decimals it has, two at most (no sign, no mark). */
export function bpText(basisPoints: number): string {
    return TWO_DECIMALS.format(basisPoints / 100);
}
