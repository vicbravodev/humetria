import { describe, expect, it } from 'vite-plus/test';

import {
    approvalRoutes,
    changedRules,
    rulesToSend,
    thresholdShown,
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
    isr_cap_warnings: true,
    undo_limited: false,
    undo_days: '5',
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
                threshold: '1.005',
            }).routes,
        ).toEqual(one);
        expect(
            approvalRoutes({ ...rules, approval_levels: '2', threshold: '0' })
                .routes,
        ).toEqual(one);
    });

    it('reads a threshold written as pesos are, with its commas and its sign', () => {
        expect(
            approvalRoutes({ ...rules, threshold: '$10,000.50' }).routes.map(
                (route) => route.label,
            ),
        ).toEqual(['Hasta $10,000.50', 'Más de $10,000.50']);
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
    it('says what changed: nothing, the one setting by its label on the screen, or how many', () => {
        expect(rulesChangedText([])).toBe('Sin cambios por guardar.');
        expect(rulesChangedText(['approval_levels'])).toBe(
            'Cambiaste «Niveles de aprobación».',
        );
        expect(rulesChangedText(['threshold'])).toBe(
            'Cambiaste «Un nivel más arriba de».',
        );
        expect(rulesChangedText(['escalation_business_days'])).toBe(
            'Cambiaste «Plazo para contestar».',
        );
        expect(rulesChangedText(['proof_business_days'])).toBe(
            'Cambiaste «Plazo para comprobar».',
        );
        expect(rulesChangedText(['block_open_advances'])).toBe(
            'Cambiaste «Un anticipo a la vez».',
        );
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
            isrCapWarnings: true,
            undoDays: null,
        });

        expect(saved).toEqual({
            approval_levels: '1',
            threshold: '',
            escalation_business_days: '3',
            proof_business_days: '10',
            block_open_advances: false,
            isr_cap_warnings: true,
            undo_limited: false,
            undo_days: '5',
        });
        expect(changedRules(saved, saved)).toEqual([]);
        expect(
            changedRules(
                { ...saved, block_open_advances: true, threshold: '500' },
                saved,
            ),
        ).toEqual(['threshold', 'block_open_advances']);
        expect(
            changedRules({ ...saved, isr_cap_warnings: false }, saved),
        ).toEqual(['isr_cap_warnings']);
        expect(rulesChangedText(['isr_cap_warnings'])).toBe(
            'Cambiaste «Topes de la ley del ISR».',
        );
    });
});

describe('the term to undo a decision of accounting (C-29)', () => {
    const saved = rulesDraftOf({
        approvalLevels: 1,
        threshold: null,
        escalationBusinessDays: 3,
        proofBusinessDays: 10,
        blockOpenAdvances: false,
        isrCapWarnings: true,
        undoDays: 8,
    });

    it('starts from the business days saved, or «Sin límite» offering five', () => {
        expect([saved.undo_limited, saved.undo_days]).toEqual([true, '8']);
    });

    it('says it changed only when what would be saved changed, by its label on the screen', () => {
        expect(changedRules({ ...saved, undo_days: '9' }, saved)).toEqual([
            'undo_days',
        ]);
        expect(changedRules({ ...saved, undo_limited: false }, saved)).toEqual([
            'undo_days',
        ]);
        // Without a limit, the days it would offer are not a change.
        const none = { ...saved, undo_limited: false };
        expect(changedRules({ ...none, undo_days: '20' }, none)).toEqual([]);
        expect(rulesChangedText(['undo_days'])).toBe(
            'Cambiaste «Plazo para deshacer una decisión».',
        );
        expect(rulesChangedText(['undo_limited'])).toBe(
            'Cambiaste «Plazo para deshacer una decisión».',
        );
    });

    it('sends the days only with a limit, and empty for «Sin límite»', () => {
        expect(rulesToSend({ ...rules, undo_limited: true }).undo_days).toBe(
            '5',
        );
        expect(rulesToSend(rules).undo_days).toBe('');
    });
});

describe('the threshold of the rules, written as pesos', () => {
    it('shows it with commas and two decimals once left, and as typed while it has the focus', () => {
        expect(thresholdShown('10000', false)).toBe('10,000.00');
        expect(thresholdShown('1,000', false)).toBe('1,000.00');
        expect(thresholdShown('1500.5', false)).toBe('1,500.50');
        expect(thresholdShown('10000', true)).toBe('10000');
        expect(thresholdShown('', false)).toBe('');
        expect(thresholdShown('1.005', false)).toBe('1.005');
        expect(thresholdShown('abc', false)).toBe('abc');
    });

    it('sends the server the plain number: no commas, no sign, empty for none', () => {
        expect(rulesToSend({ ...rules, threshold: '$10,000.00' })).toEqual({
            ...rules,
            threshold: '10000.00',
            undo_days: '',
        });
        expect(rulesToSend({ ...rules, threshold: ' 1,000 ' }).threshold).toBe(
            '1000',
        );
        expect(rulesToSend({ ...rules, threshold: '' }).threshold).toBe('');
        expect(rulesToSend({ ...rules, threshold: '1.005' }).threshold).toBe(
            '1.005',
        );
    });
});
