import { describe, expect, it } from 'vite-plus/test';

import {
    approvalRoutes,
    changedRules,
    rulesDraftOf,
    rulesChangedText,
    stepWithin,
    unitOf,
} from '@/lib/expenses/rules';

const rules = {
    approval_levels: '1',
    threshold: '10000',
    escalation_business_days: '2',
    proof_business_days: '5',
    block_open_advances: true,
};

describe('the rules of Gastos, as they would be', () => {
    it('sends a request up to the threshold through its levels and one above it through one more, accounting last', () => {
        expect(approvalRoutes(rules).routes).toEqual([
            {
                label: 'Hasta $10,000.00',
                chips: ['Su jefe', 'Contabilidad'],
            },
            {
                label: 'Más de $10,000.00',
                chips: ['Su jefe', 'Jefe de su jefe', 'Contabilidad'],
            },
        ]);
    });

    it('sends every request the same way without a threshold, or with one that is not an amount above zero', () => {
        const one = [
            {
                label: 'Cualquier monto',
                chips: ['Su jefe', 'Jefe de su jefe', 'Contabilidad'],
            },
        ];

        expect(
            approvalRoutes({ ...rules, approval_levels: '2', threshold: '' })
                .routes,
        ).toEqual(one);
        expect(
            approvalRoutes({
                ...rules,
                approval_levels: '2',
                threshold: '1,000',
            }).routes,
        ).toEqual(one);
        expect(
            approvalRoutes({ ...rules, approval_levels: '2', threshold: '0' })
                .routes,
        ).toEqual(one);
    });

    it('reads a number being typed as one', () => {
        expect(
            approvalRoutes({ ...rules, approval_levels: '', threshold: '' })
                .routes[0]?.chips,
        ).toEqual(['Su jefe', 'Contabilidad']);
    });

    it('names each level up to six, five and one more above the threshold', () => {
        expect(
            approvalRoutes({ ...rules, approval_levels: '5' }).routes[1]?.chips,
        ).toEqual([
            'Su jefe',
            'Jefe de su jefe',
            'Tercer nivel',
            'Cuarto nivel',
            'Quinto nivel',
            'Sexto nivel',
            'Contabilidad',
        ]);
    });

    it('says the terms, one day in singular', () => {
        expect(approvalRoutes(rules).terms).toBe(
            'Si alguien no contesta en 2 días hábiles, pasa al siguiente hacia arriba. Un anticipo se comprueba en 5 días hábiles después del gasto.',
        );
        expect(
            approvalRoutes({
                ...rules,
                escalation_business_days: '1',
                proof_business_days: '',
            }).terms,
        ).toBe(
            'Si alguien no contesta en 1 día hábil, pasa al siguiente hacia arriba. Un anticipo se comprueba en 1 día hábil después del gasto.',
        );
    });
});

describe('the form of the rules of Gastos', () => {
    it('says what changed: nothing, the one setting, or how many', () => {
        expect(rulesChangedText([])).toBe('Sin cambios por guardar.');
        expect(rulesChangedText(['escalation_business_days'])).toBe(
            'Cambiaste el plazo para contestar.',
        );
        expect(rulesChangedText(['threshold'])).toBe('Cambiaste el umbral.');
        expect(rulesChangedText(['approval_levels', 'threshold'])).toBe(
            'Cambiaste 2 ajustes.',
        );
    });

    it('moves a number one step inside its range, from what was typed', () => {
        expect(stepWithin('2', 1, [1, 5])).toBe('3');
        expect(stepWithin('5', 1, [1, 5])).toBe('5');
        expect(stepWithin('1', -1, [1, 5])).toBe('1');
        expect(stepWithin('', 1, [1, 30])).toBe('1');
        expect(stepWithin('99', -1, [1, 30])).toBe('30');
    });

    it('writes the unit of a number in singular for one', () => {
        expect(unitOf('1', 'nivel', 'niveles')).toBe('nivel');
        expect(unitOf('2', 'nivel', 'niveles')).toBe('niveles');
        expect(unitOf('', 'día hábil', 'días hábiles')).toBe('días hábiles');
    });

    it('starts from the rules saved, no threshold as empty, and says which changed', () => {
        const saved = rulesDraftOf({
            approvalLevels: 1,
            threshold: null,
            escalationBusinessDays: 3,
            proofBusinessDays: 10,
            blockOpenAdvances: false,
        });

        expect(saved).toEqual({
            approval_levels: '1',
            threshold: '',
            escalation_business_days: '3',
            proof_business_days: '10',
            block_open_advances: false,
        });
        expect(changedRules(saved, saved)).toEqual([]);
        expect(
            changedRules(
                { ...saved, block_open_advances: true, threshold: '500' },
                saved,
            ),
        ).toEqual(['threshold', 'block_open_advances']);
    });
});
