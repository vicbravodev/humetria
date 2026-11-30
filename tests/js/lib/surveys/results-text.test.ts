import { describe, expect, it } from 'vite-plus/test';

import {
    findingText,
    groupFigure,
    groupsTitle,
    impactLabel,
    mainValueText,
    signed,
} from '@/lib/surveys/results-text';
import type { SurveyFinding, SurveyQuestionResult } from '@/types';

function result(over: Partial<SurveyQuestionResult>): SurveyQuestionResult {
    return {
        key: 'q_useful01',
        type: 'scale',
        title: 'Útil para su trabajo',
        wordingChanged: false,
        hidden: false,
        base: 31,
        options: null,
        favorable: null,
        matrix: null,
        recommend: null,
        textCount: null,
        groups: null,
        hasHiddenGroups: false,
        hiddenGroups: [],
        restHidden: false,
        applications: null,
        ...over,
    };
}

const base: Pick<SurveyFinding, 'impact' | 'subject' | 'index'> = {
    impact: 'high',
    subject: 'Explica con claridad',
    index: false,
};

describe('the figures', () => {
    it('signs an index and writes a share with its percent', () => {
        expect(signed(42)).toBe('+42');
        expect(signed(-7)).toBe('-7');
        expect(signed(0)).toBe('0');
        expect(mainValueText('recommend', 42)).toBe('+42');
        expect(mainValueText('scale', 78)).toBe('78 %');
        expect(mainValueText('matrix', 81)).toBe('81 %');
    });

    it('names the impact', () => {
        expect(impactLabel('high')).toBe('Impacto alto');
        expect(impactLabel('medium')).toBe('Impacto medio');
        expect(impactLabel('low')).toBe('Impacto bajo');
    });
});

describe('the text of a finding', () => {
    it('writes what distinguishes, with its number and the next step', () => {
        const finding: SurveyFinding = {
            ...base,
            type: 'distinguishes',
            numbers: { promoters: 94, detractors: 56, difference: 38 },
        };

        expect(findingText(finding, 'application')).toEqual({
            label: 'Lo que distingue',
            variant: 'default',
            text: 'Lo que más separa a quienes recomiendan de quienes no: califican «Explica con claridad» 38 puntos más alto: 94 % contra 56 % favorable.',
            next: 'es lo que más mueve el índice; empieza por «Explica con claridad».',
        });
        expect(
            findingText(
                {
                    ...finding,
                    numbers: { promoters: 40, detractors: 60, difference: -20 },
                },
                'application',
            ).text,
        ).toContain('20 puntos más bajo');
    });

    it('writes the strength and the opportunity against the average', () => {
        expect(
            findingText(
                {
                    ...base,
                    type: 'strength',
                    numbers: { favorable: 91, average: 81 },
                },
                'application',
            ),
        ).toMatchObject({
            label: 'Fortaleza',
            variant: 'success',
            text: '«Explica con claridad» es lo mejor calificado: 91 % favorable.',
        });
        expect(
            findingText(
                {
                    ...base,
                    type: 'opportunity',
                    numbers: { favorable: 69, average: 81 },
                },
                'application',
            ),
        ).toMatchObject({
            label: 'Oportunidad',
            variant: 'warning',
            text: '«Explica con claridad» es lo peor calificado: 69 % favorable, contra 81 % de promedio.',
        });
    });
});

describe('the text of a change or a gap', () => {
    it('writes a change of a share and of the index, against the one before or across the sum', () => {
        const change: SurveyFinding = {
            ...base,
            type: 'change',
            numbers: { from: 64, to: 86, difference: 22 },
        };

        expect(findingText(change, 'application').text).toBe(
            '«Explica con claridad» subió de 64 % a 86 % contra la aplicación anterior.',
        );
        expect(
            findingText(
                {
                    ...change,
                    index: true,
                    numbers: { from: 46, to: 42, difference: -4 },
                },
                'pool',
            ).text,
        ).toBe(
            'El índice de recomendación bajó 4 puntos de la primera a la última aplicación: de +46 a +42.',
        );
        expect(findingText(change, 'application').next).toBe(
            'identifica qué cambió para sostenerlo.',
        );
        expect(
            findingText(
                { ...change, numbers: { from: 86, to: 64, difference: -22 } },
                'application',
            ).next,
        ).toBe('lee los comentarios para entender qué cambió.');
    });

    it('writes a gap between two groups, of a share and of the index', () => {
        const gap: SurveyFinding = {
            ...base,
            type: 'gap',
            numbers: {
                high: 81,
                low: 69,
                difference: 12,
                highGroup: 'Producción',
                lowGroup: 'Almacén',
            },
        };

        expect(findingText(gap, 'application')).toMatchObject({
            label: 'Brecha',
            variant: 'secondary',
            text: 'Almacén queda 12 puntos abajo de Producción en «Explica con claridad»: 69 % contra 81 %.',
            next: 'averigua qué hace distinto Producción y llévalo a Almacén.',
        });
        expect(
            findingText(
                {
                    ...gap,
                    index: true,
                    numbers: {
                        high: 44,
                        low: 31,
                        difference: 13,
                        highGroup: 'Laura Pérez',
                        lowGroup: 'Ricardo Treviño',
                    },
                },
                'pool',
            ).text,
        ).toBe(
            'Con Laura Pérez el índice de recomendación es 13 puntos más alto que con Ricardo Treviño: +44 contra +31.',
        );
    });
});

describe('the figure of a group under a cut', () => {
    it('shows the favorable share of a scale and a matrix', () => {
        expect(groupFigure(result({ favorable: 81 }), 30)).toEqual({
            value: '81 %',
            note: 'favorable',
        });
        expect(
            groupFigure(result({ type: 'matrix', favorable: 77 }), 30),
        ).toEqual({ value: '77 %', note: 'favorable' });
    });

    it('shows the index of a recommendation from its floor, and says so under it', () => {
        expect(
            groupFigure(
                result({
                    type: 'recommend',
                    recommend: {
                        score: 45,
                        promoters: 58,
                        passives: 29,
                        detractors: 13,
                    },
                }),
                30,
            ),
        ).toEqual({ value: '+45', note: 'índice' });
        expect(groupFigure(result({ type: 'recommend' }), 30)).toEqual({
            value: null,
            note: 'el índice se calcula desde 30 respuestas',
        });
    });

    it('shows the most chosen option of a choice', () => {
        const options = [
            { label: 'Sí', count: 26, pct: 88 },
            { label: 'No', count: 4, pct: 12 },
        ];

        expect(groupFigure(result({ type: 'yes_no', options }), 30)).toEqual({
            value: '88 %',
            note: 'Sí',
        });
        expect(
            groupFigure(
                result({
                    type: 'single_choice',
                    options: [...options].reverse(),
                }),
                30,
            ),
        ).toEqual({ value: '88 %', note: 'Sí' });
    });

    it('shows only how many answered a number or a date', () => {
        expect(groupFigure(result({ type: 'number', base: 12 }), 30)).toEqual({
            value: '12',
            note: 'respuestas',
        });
    });

    it('titles the groups by what they show and the cut', () => {
        expect(groupsTitle('scale', 'área')).toBe('Favorable por área');
        expect(groupsTitle('recommend', 'centro')).toBe('Índice por centro');
        expect(groupsTitle('multiple_choice', 'antigüedad')).toBe(
            'La más elegida, por antigüedad',
        );
        expect(groupsTitle('date', 'área')).toBe('Respuestas por área');
    });
});
