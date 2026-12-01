import { dateSpan } from '@/lib/leave/format';
import type { LeaveStartDatePeriod } from '@/types';

/** «+2» or «−2»: what a period gains or loses once the date is confirmed; null when its days stay. */
export function dayDelta(from: number, to: number): string | null {
    if (to === from) {
        return null;
    }

    return to > from ? `+${to - from}` : `−${from - to}`;
}

function line(period: LeaveStartDatePeriod): string {
    const delta = period.toDays - period.fromDays;
    const count = Math.abs(delta);
    const days =
        delta === 0
            ? ''
            : ` y ${delta > 0 ? 'suma' : 'resta'} ${count} ${count === 1 ? 'día' : 'días'}`;

    return `El periodo del ${dateSpan(period.anniversaryOn, period.anniversaryOn)} pasa del año ${period.fromYears} al ${period.toYears}${days}.`;
}

/** What confirming a corrected start date does, for its dialog: each period that moves, then what else happens. */
export function startDateConsequence(periods: LeaveStartDatePeriod[]): string {
    const moved = periods.filter(
        (period) => period.toYears !== period.fromYears,
    );

    return moved.length === 0
        ? 'Ningún periodo cambia de año. Queda en la bitácora.'
        : `${moved.map(line).join(' ')} La diferencia queda como un ajuste a tu nombre y su constancia se emite de nuevo para que la firme. Queda en la bitácora.`;
}
