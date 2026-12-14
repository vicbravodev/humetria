import { describe, expect, it } from 'vite-plus/test';

import { pendingTabs, pendingToolLabel } from '@/lib/pending';

describe('pendingTabs', () => {
    it('starts with «Todo», the sum of every tool, then each tool that applies in the menu order', () => {
        expect(
            pendingTabs({ complaints: 1, vacations: 4, expenses: 3 }, null),
        ).toEqual([
            { tool: null, label: 'Todo', count: 8, active: true },
            { tool: 'vacations', label: 'Vacaciones', count: 4, active: false },
            { tool: 'expenses', label: 'Gastos', count: 3, active: false },
            { tool: 'complaints', label: 'Quejas', count: 1, active: false },
        ]);
    });

    it('marks the tool chosen, and keeps a tool that applies with nothing waiting', () => {
        expect(
            pendingTabs({ telework: 0, screenings: 2 }, 'screenings'),
        ).toEqual([
            { tool: null, label: 'Todo', count: 2, active: false },
            { tool: 'telework', label: 'NOM-037', count: 0, active: false },
            { tool: 'screenings', label: 'Guía I', count: 2, active: true },
        ]);
    });

    it('names every tool of the inbox', () => {
        expect(
            [
                'vacations',
                'expenses',
                'attendance',
                'onboarding',
                'signups',
                'recruitment',
                'complaints',
                'telework',
                'screenings',
                'channels',
            ].map(pendingToolLabel),
        ).toEqual([
            'Vacaciones',
            'Gastos',
            'Asistencia',
            'Ingresos',
            'Solicitudes de alta',
            'Reclutamiento',
            'Quejas',
            'NOM-037',
            'Guía I',
            'Canales',
        ]);
    });

    it('puts the requests of alta right after Ingresos in the menu', () => {
        expect(
            pendingTabs(
                { recruitment: 1, signups: 2, onboarding: 0 },
                'signups',
            ),
        ).toEqual([
            { tool: null, label: 'Todo', count: 3, active: false },
            { tool: 'onboarding', label: 'Ingresos', count: 0, active: false },
            {
                tool: 'signups',
                label: 'Solicitudes de alta',
                count: 2,
                active: true,
            },
            {
                tool: 'recruitment',
                label: 'Reclutamiento',
                count: 1,
                active: false,
            },
        ]);
    });

    it('leaves out a tool it does not know rather than guessing its name', () => {
        expect(pendingTabs({ payroll: 3 }, null)).toEqual([
            { tool: null, label: 'Todo', count: 3, active: true },
        ]);
        expect(pendingToolLabel('payroll')).toBe('payroll');
    });
});
