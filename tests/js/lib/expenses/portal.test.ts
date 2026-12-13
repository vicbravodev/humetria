import { describe, expect, it } from 'vite-plus/test';

import {
    attentionTitle,
    cancelNote,
    dueLabel,
    linesTotal,
    portalScreen,
    proofFigures,
    waitingSteps,
} from '@/lib/expenses/portal';
import type { PortalExpenseAttention, PortalExpenseDetail } from '@/types';
import { line } from '../../support/expense-case';

const ITEM: PortalExpenseAttention = {
    id: 'r1',
    kind: 'prove',
    reason: 'Expo Monterrey',
    startsOn: '2026-11-09',
    endsOn: '2026-11-11',
    released: '12000.00',
    proven: '7968.28',
    proofDueOn: '2026-11-18',
    rejected: 0,
    owed: null,
};

describe('how long the person has to prove an advance', () => {
    it('counts the days left, one in the singular, today, and once it went by the day it was', () => {
        expect(dueLabel('2026-11-14', '2026-11-18')).toBe('Faltan 4 días');
        expect(dueLabel('2026-11-17', '2026-11-18')).toBe('Falta 1 día');
        expect(dueLabel('2026-11-18', '2026-11-18')).toBe('Vence hoy');
        expect(dueLabel('2026-11-19', '2026-11-18')).toBe(
            'Venció el 18 nov 2026',
        );
    });

    it('counts across a month and a change of hour', () => {
        expect(dueLabel('2026-10-31', '2026-11-02')).toBe('Faltan 2 días');
    });
});

describe('what waits on the person, said as what to do', () => {
    it('names each thing by what the person does next', () => {
        expect(attentionTitle(ITEM)).toBe('Comprobar anticipo');
        expect(attentionTitle({ ...ITEM, kind: 'overdue' })).toBe(
            'Su plazo venció',
        );
        expect(attentionTitle({ ...ITEM, kind: 'fix', rejected: 1 })).toBe(
            'Corrija 1 comprobante',
        );
        expect(attentionTitle({ ...ITEM, kind: 'fix', rejected: 3 })).toBe(
            'Corrija 3 comprobantes',
        );
        expect(
            attentionTitle({ ...ITEM, kind: 'return', owed: '800.00' }),
        ).toBe('Devuelva $800.00');
    });
});

const REQUEST: PortalExpenseDetail = {
    id: 'r1',
    kind: 'advance',
    kindLabel: 'Anticipo',
    startsOn: '2026-11-09',
    endsOn: '2026-11-11',
    reason: 'Expo Monterrey',
    amount: '12000.00',
    status: 'released',
    statusLabel: 'Entregado',
    project: null,
    approver: null,
    returned: null,
    released: '12000.00',
    proofDueOn: '2026-11-18',
    overdue: false,
    askedOn: '2026-11-02',
    escalationDays: null,
};

describe('which screen a request of the person is', () => {
    it('proves an advance given, or says its day went by', () => {
        expect(portalScreen(REQUEST, [])).toBe('prove');
        expect(portalScreen({ ...REQUEST, overdue: true }, [])).toBe('overdue');
    });

    it('asks to fix what accounting rejected while it is in review', () => {
        const review = { ...REQUEST, status: 'in_review' as const };
        expect(portalScreen(review, [line({ status: 'rejected' })])).toBe(
            'fix',
        );
        expect(portalScreen(review, [line({ status: 'accepted' })])).toBe(
            'detail',
        );
    });

    it('tells what was left over to return, and where a request waits', () => {
        expect(
            portalScreen(
                { ...REQUEST, status: 'approved', returned: '66.80' },
                [],
            ),
        ).toBe('leftover');
        expect(
            portalScreen({ ...REQUEST, status: 'awaiting_manager' }, []),
        ).toBe('waiting');
        expect(
            portalScreen({ ...REQUEST, status: 'awaiting_accounting' }, []),
        ).toBe('waiting');
        expect(portalScreen({ ...REQUEST, status: 'settled' }, [])).toBe(
            'detail',
        );
    });
});

describe('the money of an advance being proven', () => {
    it('splits what was spent into accepted (for what was recognized), still to review and what is left to prove', () => {
        expect(
            proofFigures('12000.00', [
                line({
                    status: 'accepted',
                    amount: '8000.00',
                    accepted: '7968.28',
                }),
                line({ status: 'pending', amount: '2919.92' }),
                line({ status: 'rejected', amount: '500.00' }),
                line({
                    phase: 'estimate',
                    status: 'pending',
                    amount: '9000.00',
                }),
            ]),
        ).toEqual({
            given: 1_200_000,
            accepted: 796_828,
            pending: 291_992,
            left: 111_180,
            company: 0,
        });
    });

    it('sets apart what the company paid with its card or its wallet: it is never proven of the advance', () => {
        expect(
            proofFigures('1000.00', [
                line({ status: 'accepted', amount: '300.00' }),
                line({ status: 'pending', amount: '200.00' }),
                line({
                    status: 'accepted',
                    amount: '400.00',
                    paidWith: 'company_card',
                }),
                line({
                    status: 'pending',
                    amount: '150.00',
                    paidWith: 'company_wallet',
                }),
                line({
                    status: 'rejected',
                    amount: '90.00',
                    paidWith: 'company_wallet',
                }),
            ]),
        ).toEqual({
            given: 100_000,
            accepted: 30_000,
            pending: 20_000,
            left: 50_000,
            company: 55_000,
        });
    });

    it('never leaves less than nothing to prove', () => {
        expect(
            proofFigures('100.00', [
                line({ status: 'pending', amount: '150.00' }),
            ]).left,
        ).toBe(0);
    });
});

describe('where a request that waits goes', () => {
    it('follows an advance from sent to its manager, with the days before it goes up, to its money', () => {
        expect(
            waitingSteps({
                ...REQUEST,
                status: 'awaiting_manager',
                approver: 'Beto Ruiz',
                escalationDays: 2,
            }),
        ).toEqual([
            { title: 'Enviada', meta: '2 nov 2026', state: 'done' },
            {
                title: 'Con Beto Ruiz',
                meta: 'Si no contesta en 2 días hábiles, pasa a su jefe.',
                state: 'now',
            },
            { title: 'Entrega del dinero', meta: null, state: 'next' },
        ]);
    });

    it('follows a reimbursement with accounting to its payment', () => {
        expect(
            waitingSteps({
                ...REQUEST,
                kind: 'reimbursement',
                status: 'awaiting_accounting',
            }).slice(1),
        ).toEqual([
            { title: 'Con contabilidad', meta: null, state: 'now' },
            { title: 'Pago del reembolso', meta: null, state: 'next' },
        ]);
    });
});

describe('the total of what a request asks for, as it is written', () => {
    it('adds what can be read, with commas, and leaves out what cannot', () => {
        expect(linesTotal(['7000', '1,600.50', '', 'mil', '0.5'])).toBe(
            860_100,
        );
        expect(linesTotal([])).toBe(0);
    });
});

describe('what cancelling a request means for the person', () => {
    it('says what was given and not proven is returned, that a reimbursement leaves its expenses out of «Por enviar», or only that it stops', () => {
        expect(cancelNote('advance', true)).toBe(
            'Lo que no comprobó del anticipo tendrá que devolverlo.',
        );
        expect(cancelNote('reimbursement', false)).toBe(
            'Ya no lo revisará nadie. Sus gastos no regresan a «Por enviar» y sus facturas quedan libres para usarlas otra vez.',
        );
        expect(cancelNote('advance', false)).toBe(
            'Ya no seguirá su camino. Puede pedir otra cuando la necesite.',
        );
    });
});
