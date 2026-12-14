import type {
    ExpenseRequestDetail,
    ExpenseShortfall,
    PortalExpenseLine,
} from '@/types';

/** A settled advance of Diego (lienzo FaltoDinero), the reimbursement of what it did not cover, and one line of what he spent. */
export const ADVANCE: ExpenseRequestDetail = {
    id: 'r1',
    name: 'Diego Herrera Luna',
    kind: 'advance',
    kindLabel: 'Anticipo',
    status: 'settled',
    statusLabel: 'Liquidada',
    overdue: false,
    reason: 'Visita a cliente',
    project: 'Visita a cliente en Saltillo',
    startsOn: '2026-12-02',
    endsOn: '2026-12-04',
    askedOn: '2026-11-28',
    amount: '14500.00',
    released: '14500.00',
    releasedOn: '2026-11-30',
    proofDueOn: '2026-12-11',
    approver: null,
    level: 1,
    levels: 1,
    proven: '15320.00',
    owed: null,
    returned: null,
    settledOn: '2026-12-08',
    shortfall: null,
    parentId: null,
    overdueResolution: null,
    toPay: null,
    center: 'Oficinas Querétaro',
    area: 'Ventas',
};

export const SHORTFALL: ExpenseShortfall = {
    id: 'r2',
    amount: '820.00',
    status: 'awaiting_manager',
    statusLabel: 'Con su jefe',
    approver: 'Beto Ruiz',
    level: 1,
    levels: 1,
    createdOn: '2026-12-08',
    stepStartedOn: '2026-12-08',
    settledOn: null,
    escalationDays: 3,
};

export function line(overrides: Partial<PortalExpenseLine>): PortalExpenseLine {
    return {
        id: 'l',
        phase: 'actual',
        status: 'accepted',
        rejectionReason: null,
        category: 'Hospedaje',
        amount: '100.00',
        accepted: null,
        exceedsPolicy: false,
        spentOn: '2026-12-02',
        description: null,
        overrunReason: null,
        receipts: ['xml'],
        deductible: true,
        paidWith: 'own',
        sat: 'valid',
        invoiceTotal: null,
        ...overrides,
    };
}
