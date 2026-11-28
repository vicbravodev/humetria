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
