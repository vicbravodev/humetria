import { mxnWithCode } from '@/lib/mxn';

const TENTHS = new Intl.NumberFormat('es-MX', { maximumFractionDigits: 1 });

/** "$608.50 MXN" for "608.5": an amount as the editor types it, as a loose figure. */
export function amountText(typed: string): string {
    const pesos = Number(typed);

    return mxnWithCode(Number.isFinite(pesos) ? Math.round(pesos * 100) : 0);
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
