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

/** How much of what was proven is not deductible; nothing to say when nothing was proven. */
export function nonDeductibleText(percent: number | null): string {
    return percent === null
        ? 'Nada comprobado aún'
        : `${percent} % no deducible`;
}
