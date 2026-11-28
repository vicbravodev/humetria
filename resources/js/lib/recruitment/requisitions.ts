import type {
    BadgeVariant,
    RequisitionRow,
    RequisitionStatus,
    RequisitionTab,
} from '@/types';

export const REQUISITION_TABS: {
    tab: RequisitionTab;
    label: string;
    needsAction?: boolean;
}[] = [
    { tab: 'pending', label: 'Por aprobar', needsAction: true },
    { tab: 'approved', label: 'Aprobadas' },
    { tab: 'rejected', label: 'Rechazadas' },
    { tab: 'all', label: 'Todas' },
];

export const REQUISITION_STATUS: Record<
    RequisitionStatus,
    { label: string; variant: BadgeVariant }
> = {
    pending: { label: 'Por aprobar', variant: 'warning' },
    changes_requested: { label: 'Cambio pedido al jefe', variant: 'outline' },
    approved: { label: 'Aprobada', variant: 'success' },
    rejected: { label: 'Rechazada', variant: 'secondary' },
    withdrawn: { label: 'Retirada', variant: 'outline' },
};

/** The query of the queue, without what is empty. */
export function requisitionQuery(filters: {
    q: string;
    tab: RequisitionTab;
}): Partial<Record<'q' | 'tab', string>> {
    return {
        ...(filters.tab === 'pending' ? {} : { tab: filters.tab }),
        ...(filters.q === '' ? {} : { q: filters.q }),
    };
}

const PESOS = new Intl.NumberFormat('es-MX', {
    style: 'currency',
    currency: 'MXN',
    maximumFractionDigits: 0,
});

const UNITS: Record<string, string> = {
    MONTH: 'al mes',
    DAY: 'al día',
    HOUR: 'por hora',
};

/** «$10,500 a $12,000 al mes», or «Sin rango» when the manager gave none. */
export function rangeText(salary: RequisitionRow['salary']): string {
    if (salary.min === null || salary.max === null) {
        return 'Sin rango';
    }

    const unit = salary.unit === null ? '' : ` ${UNITS[salary.unit] ?? ''}`;
    const min = PESOS.format(salary.min / 100);

    return salary.min === salary.max
        ? `${min}${unit}`.trimEnd()
        : `${min} a ${PESOS.format(salary.max / 100)}${unit}`.trimEnd();
}

/** «Hoy», «Ayer», «Hace 6 días». */
export function waitText(days: number): string {
    if (days <= 0) {
        return 'Hoy';
    }

    return days === 1 ? 'Ayer' : `Hace ${days} días`;
}

/** «Nueva» or «Reemplazo de Martha Ríos». */
export function reasonText(row: Pick<RequisitionRow, 'reason' | 'replaces'>) {
    if (row.reason === 'new') {
        return 'Nueva';
    }

    return row.replaces === null ? 'Reemplazo' : `Reemplazo de ${row.replaces}`;
}
