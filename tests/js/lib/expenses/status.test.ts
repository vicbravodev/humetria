import { describe, expect, it } from 'vite-plus/test';

import { expenseStatusTone, withWhom } from '@/lib/expenses/status';

describe('the status of a request of Gastos', () => {
    it('puts what waits for someone in the accent', () => {
        expect(expenseStatusTone('awaiting_manager')).toBe('default');
        expect(expenseStatusTone('in_review')).toBe('default');
        expect(expenseStatusTone('released')).toBe('success');
        expect(expenseStatusTone('rejected')).toBe('destructive');
        expect(expenseStatusTone('cancelled')).toBe('secondary');
    });

    it('takes the tone of «Vencido» from its label, whatever its status', () => {
        expect(expenseStatusTone('released', 'Vencido')).toBe('destructive');
        expect(expenseStatusTone('in_review', 'Vencido')).toBe('destructive');
        expect(expenseStatusTone('released', 'Entregado')).toBe('success');
        expect(expenseStatusTone('in_review', 'En revisión')).toBe('default');
    });

    it('says who has it: the manager by name, or accounting', () => {
        expect(withWhom('awaiting_manager', 'Beto Ruiz')).toBe(
            'La tiene Beto Ruiz.',
        );
        expect(withWhom('awaiting_accounting', null)).toBe(
            'La tiene contabilidad.',
        );
        expect(withWhom('in_review', null)).toBe('La tiene contabilidad.');
        expect(withWhom('awaiting_manager', null)).toBeNull();
        expect(withWhom('released', null)).toBeNull();
    });
});
