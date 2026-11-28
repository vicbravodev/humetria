import { fromCalendarDate, toCalendarDate } from '@/lib/calendar-date';
import { dateSpan } from '@/lib/leave/format';
import type { ExpenseDashboardFilters, ExpenseDashboardLine } from '@/types';

/** The query of the dashboard: the period always, and only the filters chosen. */
export function dashboardQuery(
    filters: ExpenseDashboardFilters,
): Record<string, string> {
    const chosen = {
        center: filters.center?.value,
        area: filters.area?.value,
        person: filters.person?.value,
        category: filters.category ?? undefined,
        project: filters.project ?? undefined,
    };

    return {
        from: filters.from,
        to: filters.to,
        ...Object.fromEntries(
            Object.entries(chosen).filter(
                (entry): entry is [string, string] => entry[1] !== undefined,
            ),
        ),
    };
}

const LINE_STATUS: Record<ExpenseDashboardLine['status'], string> = {
    pending: 'Por revisar',
    accepted: 'Aceptado',
    rejected: 'Rechazado',
};

/** Where an actual line stands with accounting. */
export function lineStatusLabel(
    status: ExpenseDashboardLine['status'],
): string {
    return LINE_STATUS[status];
}

/**
 * What was proven against what was approved, and how much of it is deductible: «82 % de lo aprobado · 82 % deducible»;
 * each part only when there is something to say.
 */
export function provenText(
    provenPercent: number | null,
    nonDeductiblePercent: number | null,
): string {
    const deductible =
        nonDeductiblePercent === null
            ? 'Nada comprobado aún'
            : `${100 - nonDeductiblePercent} % deducible`;

    return provenPercent === null
        ? deductible
        : `${provenPercent} % de lo aprobado · ${deductible}`;
}

const MONTHS = [
    'ene.',
    'feb.',
    'mar.',
    'abr.',
    'may.',
    'jun.',
    'jul.',
    'ago.',
    'sept.',
    'oct.',
    'nov.',
    'dic.',
];

/** A month, `YYYY-MM`, short: «oct.». */
export function monthShort(month: string): string {
    return MONTHS[Number(month.slice(5, 7)) - 1] ?? month;
}

/**
 * How the month moved against `before` (`YYYY-MM`): «↑ 12 % vs. oct.» with `unit` «%», «↓ 2 vs. oct.» without it; «Igual
 * que oct.» when it did not; nothing when there is nothing to compare.
 */
export function changeText(
    change: number | null,
    before: string,
    unit: '%' | '',
): string | null {
    if (change === null) {
        return null;
    }

    const month = monthShort(before);

    if (change === 0) {
        return `Igual que ${month}`;
    }

    return `${change > 0 ? '↑' : '↓'} ${Math.abs(change)}${unit === '' ? '' : ' %'} vs. ${month}`;
}

const monthAndYear = new Intl.DateTimeFormat('es-MX', {
    month: 'long',
    year: 'numeric',
});

/**
 * The period of the dashboard as its description says it (lienzo Main): «en noviembre de 2026» for a whole month, «del 1
 * al 15 de noviembre de 2026» for any other span, «el 3 de noviembre de 2026» for one day.
 */
export function periodText(from: string, to: string): string {
    const first = fromCalendarDate(from);
    const last = fromCalendarDate(to);

    if (first === undefined || last === undefined) {
        return '';
    }

    const monthEnd = new Date(first.getFullYear(), first.getMonth() + 1, 0);

    if (first.getDate() === 1 && toCalendarDate(monthEnd) === to) {
        return `en ${monthAndYear.format(first)}`;
    }

    return `${from === to ? 'el' : 'del'} ${dateSpan(from, to)}`;
}

/** What the header of the Resumen says (lienzo Main): what it shows and, once there is something, of which period. */
export function summaryDescription(
    hasRequests: boolean,
    filters: { from: string; to: string },
): string {
    const period = hasRequests
        ? ` ${periodText(filters.from, filters.to)}`
        : '';

    return `Lo que se aprobó y se comprobó${period}, por centro, área, persona, categoría y proyecto.`;
}
