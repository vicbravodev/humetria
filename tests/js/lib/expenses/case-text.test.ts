import { describe, expect, it } from 'vite-plus/test';

import { caseStory } from '@/lib/expenses/case-text';
import { ADVANCE, SHORTFALL } from '../../support/expense-case';

describe('what a case says happened', () => {
    it('says how much more was spent than given, and what is still to be received or was', () => {
        expect(caseStory({ ...ADVANCE, shortfall: SHORTFALL })).toEqual({
            headline: 'Diego gastó $820.00 más de lo que se le entregó',
            explanation:
                'Todo lo que comprobó fue aceptado y pasó de lo que se le entregó. Se cerró el anticipo y se abrió un reembolso por $820.00, que sigue el camino normal: sus jefes lo aprueban y contabilidad se lo paga.',
            gap: { label: 'Le falta recibir', cents: 82_000 },
            next: 'Reembolso por la diferencia',
        });
        expect(
            caseStory({
                ...ADVANCE,
                shortfall: {
                    ...SHORTFALL,
                    status: 'settled',
                    settledOn: '2026-12-10',
                },
            })?.gap.label,
        ).toBe('Se le reembolsó');
    });

    it('says what was left over, to return or returned', () => {
        const waiting = {
            ...ADVANCE,
            status: 'approved' as const,
            proven: '14433.20',
            owed: '66.80',
        };

        expect(caseStory(waiting)).toEqual({
            headline: 'A Diego le sobraron $66.80 del anticipo',
            explanation:
                'Todo lo que comprobó fue aceptado y gastó menos de lo que se le entregó. Devuelve $66.80 a la empresa; cuando contabilidad confirme que lo recibió, el anticipo queda liquidado.',
            gap: { label: 'Por devolver', cents: 6_680 },
            next: 'Devolución de lo que sobró',
        });
        expect(
            caseStory({
                ...waiting,
                status: 'settled',
                owed: null,
                returned: '66.80',
            }),
        ).toMatchObject({
            explanation:
                'Todo lo que comprobó fue aceptado y gastó menos de lo que se le entregó. Devolvió $66.80 y el anticipo quedó liquidado.',
            gap: { label: 'Devolvió', cents: 6_680 },
        });
    });

    it('says how much was not proven by its day, and how it was resolved', () => {
        const overdue = {
            ...ADVANCE,
            status: 'released' as const,
            overdue: true,
            released: '3500.00',
            proven: '1400.00',
            proofDueOn: '2026-11-25',
        };

        expect(caseStory(overdue)).toEqual({
            headline: 'Diego no comprobó $2,100.00 a tiempo',
            explanation:
                'El plazo para comprobar venció el 25 nov 2026 y faltan $2,100.00. Contabilidad registra qué se hizo con lo que falta; la plataforma no mueve dinero ni calcula impuestos.',
            gap: { label: 'Falta comprobar', cents: 210_000 },
            next: 'Resolver lo que falta',
        });
        expect(
            caseStory({
                ...overdue,
                overdue: false,
                status: 'settled',
                overdueResolution: 'Descuento por nómina',
            }),
        ).toMatchObject({
            explanation:
                'El plazo para comprobar venció el 25 nov 2026 y faltaron $2,100.00. Se resolvió: Descuento por nómina.',
            gap: { label: 'No se comprobó', cents: 210_000 },
        });
        expect(
            caseStory({ ...overdue, proofDueOn: null })?.explanation,
        ).toMatch(/^El plazo para comprobar venció y faltan/);
    });

    it('says nothing of an advance that came out even', () => {
        expect(caseStory(ADVANCE)).toBeNull();
    });
});
