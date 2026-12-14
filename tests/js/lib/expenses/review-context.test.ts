import { describe, expect, it } from 'vite-plus/test';

import { contextCells } from '@/lib/expenses/review-context';
import type { ExpenseApprovalStep, ExpenseRequestDetail } from '@/types';

const REQUEST: ExpenseRequestDetail = {
    id: 'r1',
    name: 'Ana Solís Herrera',
    kind: 'advance',
    kindLabel: 'Anticipo',
    status: 'in_review',
    statusLabel: 'En revisión',
    reason: 'Expo Industrial',
    project: 'Expo Industrial Monterrey 2026',
    startsOn: '2026-11-09',
    endsOn: '2026-11-11',
    askedOn: '2026-11-02',
    amount: '12000.00',
    released: '12000.00',
    releasedOn: '2026-11-06',
    proofDueOn: '2026-11-18',
    approver: null,
    level: 1,
    levels: 1,
    proven: '0.00',
    owed: null,
    returned: null,
    overdue: false,
    settledOn: null,
    shortfall: null,
    parentId: null,
    overdueResolution: null,
    toPay: null,
    center: 'Oficinas Querétaro',
    area: 'Ventas',
};

const APPROVED: ExpenseApprovalStep = {
    id: 'a1',
    step: 'Nivel 1',
    who: 'Beto Ruiz',
    decision: 'approved',
    decisionLabel: 'Aprobó',
    decidedOn: '2026-11-05',
    reason: null,
    undone: false,
};

describe('the strip over the review of a request', () => {
    it('says who asked and where they work, the days and project, who approved and when it was given, and until when to prove it', () => {
        expect(
            contextCells(
                REQUEST,
                [
                    APPROVED,
                    {
                        ...APPROVED,
                        id: 'a2',
                        step: 'Contabilidad',
                        who: 'Rocío',
                    },
                ],
                '2026-11-14',
            ),
        ).toEqual([
            {
                label: 'Persona',
                value: 'Ana Solís Herrera',
                meta: 'Oficinas Querétaro · Ventas',
            },
            {
                label: 'Fechas',
                value: '9 al 11 nov 2026',
                meta: 'Proyecto: Expo Industrial Monterrey 2026',
            },
            {
                label: 'Aprobó',
                value: 'Beto Ruiz',
                meta: '5 nov 2026 · entregado el 6 nov 2026',
            },
            {
                label: 'Comprobar a más tardar',
                value: '18 nov 2026',
                meta: 'Faltan 4 días',
            },
        ]);
    });

    it('says who has it while nobody approved, and when it was asked without a day to prove it', () => {
        expect(
            contextCells(
                {
                    ...REQUEST,
                    kind: 'reimbursement',
                    status: 'awaiting_manager',
                    project: null,
                    center: null,
                    area: null,
                    released: null,
                    releasedOn: null,
                    proofDueOn: null,
                    approver: 'Beto Ruiz',
                },
                [],
                '2026-11-14',
            ),
        ).toEqual([
            { label: 'Persona', value: 'Ana Solís Herrera', meta: null },
            { label: 'Fechas', value: '9 al 11 nov 2026', meta: null },
            { label: 'La tiene', value: 'Beto Ruiz', meta: null },
            { label: 'Pedida el', value: '2 nov 2026', meta: null },
        ]);
    });

    it('says no days are left once the advance is no longer to be proven', () => {
        expect(
            contextCells(
                { ...REQUEST, status: 'settled' },
                [APPROVED],
                '2026-11-30',
            )[3],
        ).toEqual({
            label: 'Comprobar a más tardar',
            value: '18 nov 2026',
            meta: null,
        });
        expect(
            contextCells({ ...REQUEST, approver: null }, [], '2026-11-14')[2],
        ).toEqual({
            label: 'Aprobó',
            value: '—',
            meta: 'Entregado el 6 nov 2026',
        });
    });
});
