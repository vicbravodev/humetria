import { describe, expect, it } from 'vitest';
import {
    firstStepNotice,
    markName,
    nextSteps,
    stepThatProceeds,
    suggestedSteps,
} from '@/lib/attendance/next-step';

describe('nextSteps', () => {
    it.each([
        { next: ['start'], type: 'start', label: 'Marcar entrada', others: [] },
        {
            next: ['break_start', 'end'],
            type: 'break_start',
            label: 'Salir a comer',
            others: ['end'],
        },
        {
            next: ['break_end', 'end'],
            type: 'break_end',
            label: 'Regresar de comer',
            others: ['end'],
        },
    ])(
        'offers $next with the first as the big button',
        ({ next, type, label, others }) => {
            const steps = nextSteps(next);

            expect(steps.primary).toEqual({ type, label });
            expect(steps.others.map((step) => step.type)).toEqual(others);
        },
    );

    it('names the end of the day', () => {
        expect(nextSteps(['end']).primary).toEqual({
            type: 'end',
            label: 'Marcar salida',
        });
    });

    it('leaves out what is not a mark, and has no button when nothing is left', () => {
        expect(nextSteps(['lunch', 'start'])).toEqual({
            primary: { type: 'start', label: 'Marcar entrada' },
            others: [],
        });
        expect(nextSteps([])).toEqual({ primary: null, others: [] });
    });
});

describe('markName', () => {
    it.each([
        ['start', 'Entrada'],
        ['break_start', 'Salida a comer'],
        ['break_end', 'Regreso de comer'],
        ['end', 'Salida'],
        ['lunch', 'Marca'],
    ])('names %s in the day as %s', (type, name) => {
        expect(markName(type)).toBe(name);
    });
});

describe('stepThatProceeds', () => {
    it('is the step tapped when it proceeds, or else the first one the server offers: no signature is spent on one that does not (hallazgo 27)', () => {
        expect(stepThatProceeds('break_start', ['break_start', 'end'])).toBe(
            'break_start',
        );
        expect(stepThatProceeds('break_start', ['start'])).toBe('start');
        expect(stepThatProceeds('end', ['x', 'break_end'])).toBe('break_end');
    });

    it('is the step tapped when the server offered none it knows', () => {
        expect(stepThatProceeds('end', [])).toBe('end');
    });
});

describe('firstStepNotice', () => {
    it('says which step goes first', () => {
        expect(firstStepNotice(['start'])).toBe('Primero marque su entrada.');
        expect(firstStepNotice(['break_end', 'end'])).toBe(
            'Primero marque su regreso de comer.',
        );
        expect(firstStepNotice([])).toBe('Ese paso no corresponde ahora.');
    });
});

describe('suggestedSteps (spec 4, one case per row of its table)', () => {
    const day = {
        next: ['break_start', 'end'],
        hadBreak: false,
        early: null,
        returning: false,
    };
    const shape = (steps: ReturnType<typeof suggestedSteps>) => ({
        primary: steps.primary?.label ?? null,
        others: steps.others.map((step) => `${step.type}:${step.label}`),
        confirm: steps.confirm,
    });

    it.each([
        {
            row: 'no marks',
            day: { ...day, next: ['start'] },
            primary: 'Marcar entrada',
            others: [],
            confirm: [],
        },
        {
            row: 'working, no break, more than 60 min left',
            day: { ...day, early: true },
            primary: 'Salir a comer',
            others: ['end:Marcar salida'],
            confirm: ['end'],
        },
        {
            row: 'working, no break, 60 min or less left',
            day: { ...day, early: false },
            primary: 'Marcar salida',
            others: ['break_start:Salir a comer'],
            confirm: [],
        },
        {
            row: 'on the break',
            day: { ...day, next: ['break_end', 'end'], early: false },
            primary: 'Regresar de comer',
            others: ['end:Terminar mi jornada'],
            confirm: ['end'],
        },
        {
            row: 'back from the break, more than 60 min left',
            day: { ...day, hadBreak: true, early: true },
            primary: 'Marcar salida',
            others: ['break_start:Otra pausa'],
            confirm: ['end', 'break_start'],
        },
        {
            row: 'back from the break, 60 min or less left',
            day: { ...day, hadBreak: true, early: false },
            primary: 'Marcar salida',
            others: ['break_start:Otra pausa'],
            confirm: [],
        },
        {
            row: 'day ended, within the window of a return',
            day: { ...day, next: ['start'], hadBreak: true, returning: true },
            primary: null,
            others: ['start:Regresé a trabajar'],
            confirm: [],
        },
        {
            row: 'no schedule, working: the meal first, nothing asked',
            day,
            primary: 'Salir a comer',
            others: ['end:Marcar salida'],
            confirm: [],
        },
        {
            row: 'no schedule, on the break: asked, always',
            day: { ...day, next: ['break_end', 'end'] },
            primary: 'Regresar de comer',
            others: ['end:Terminar mi jornada'],
            confirm: ['end'],
        },
        {
            row: 'no schedule, back from the break: nothing asked',
            day: { ...day, hadBreak: true },
            primary: 'Marcar salida',
            others: ['break_start:Otra pausa'],
            confirm: [],
        },
    ])('$row', ({ day, primary, others, confirm }) => {
        expect(shape(suggestedSteps(day))).toEqual({
            primary,
            others,
            confirm,
        });
    });

    it('offers the start of a forgotten day as a start, and only what the server allows', () => {
        expect(
            shape(
                suggestedSteps({
                    next: ['start'],
                    hadBreak: true,
                    early: true,
                    returning: false,
                }),
            ),
        ).toEqual({ primary: 'Marcar entrada', others: [], confirm: [] });
        expect(
            shape(
                suggestedSteps({
                    next: [],
                    hadBreak: false,
                    early: null,
                    returning: false,
                }),
            ),
        ).toEqual({ primary: null, others: [], confirm: [] });
    });
});
