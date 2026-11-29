import { describe, expect, it } from 'vite-plus/test';

import {
    aiVacancyId,
    BLANK_VACANCY,
    savedSections,
} from '@/lib/recruitment/vacancy-form';

describe('aiVacancyId', () => {
    const saved = { ...BLANK_VACANCY, id: 'v-1', aiEnabled: true };

    it('is the saved vacancy when the company and the vacancy use the AI', () => {
        expect(aiVacancyId(saved, true)).toBe('v-1');
    });

    it('is null for a new vacancy, without AI in the company or in the vacancy', () => {
        expect(aiVacancyId(null, true)).toBeNull();
        expect(aiVacancyId(saved, false)).toBeNull();
        expect(aiVacancyId({ ...saved, aiEnabled: false }, true)).toBeNull();
    });
});

describe('savedSections', () => {
    it('says how each section of the editor stands as it was saved', () => {
        expect(
            savedSections(
                {
                    ...BLANK_VACANCY,
                    title: 'Operador',
                    salaryMin: null,
                    hiringManagerEmployeeId: null,
                },
                { criteria: 3, questions: 1 },
            ),
        ).toEqual({
            'vacancy-job': 'Listo',
            'vacancy-salary': 'Falta salario',
            'vacancy-profile': '3 criterios',
            'vacancy-questions': '1 pregunta',
            'vacancy-team': 'Sin jefe',
            'vacancy-publication': 'Pública',
        });
    });

    it('says what a new vacancy lacks', () => {
        expect(
            savedSections(
                {
                    ...BLANK_VACANCY,
                    salaryMin: 38_000,
                    salaryMax: 42_000,
                    hiringManagerEmployeeId: 'e1',
                },
                { criteria: 0, questions: 0 },
            ),
        ).toMatchObject({
            'vacancy-job': 'Falta el puesto',
            'vacancy-salary': 'Listo',
            'vacancy-profile': 'Sin criterios',
            'vacancy-questions': 'Sin preguntas',
            'vacancy-team': 'Listo',
        });
    });
});

describe('savedSections, publication and kits', () => {
    it('says who sees the vacancy and how many interview kits have questions', () => {
        const states = savedSections(
            { ...BLANK_VACANCY, audience: 'internal' },
            { criteria: 0, questions: 0, kits: { stages: 2, ready: 1 } },
        );

        expect(states['vacancy-publication']).toBe('Solo interna');
        expect(states['vacancy-kits']).toBe('1 de 2 con preguntas');
    });

    it('says when no kit has questions, and leaves kits out without interview stages', () => {
        expect(
            savedSections(BLANK_VACANCY, {
                criteria: 0,
                questions: 0,
                kits: { stages: 2, ready: 0 },
            })['vacancy-kits'],
        ).toBe('Sin preguntas');
        expect(
            savedSections(BLANK_VACANCY, {
                criteria: 0,
                questions: 0,
                kits: { stages: 0, ready: 0 },
            })['vacancy-kits'],
        ).toBeUndefined();
    });
});
