import { describe, expect, it } from 'vite-plus/test';

import {
    anonymityText,
    closedText,
    hasProtectedScore,
    hiddenQuestionsText,
    surveyPrivacyText,
    mostMentions,
    lowestFirst,
    sectionScore,
    mapColumns,
    participationText,
    resultsReading,
    subtractionText,
    tierOf,
    topicOrder,
} from '@/lib/engagement/results';
import type {
    EngagementDriver,
    EngagementGroup,
    EngagementPriority,
} from '@/types';

const driver = (key: string, score: number | null = 60): EngagementDriver => ({
    key,
    label: key,
    descriptive: false,
    partial: false,
    favorable: score,
    score,
    delta: null,
    items: [],
});

const priority = (
    key: string,
    level: 'high' | 'medium',
): EngagementPriority => ({
    driver: key,
    label: `Tema ${key}`,
    level,
    levelLabel: level === 'high' ? 'Alta' : 'Media',
});

describe('resultsReading', () => {
    it('says how many of every ten answers are favorable and where to act first', () => {
        expect(resultsReading(62, [priority('recognition', 'high')])).toBe(
            '6 de cada 10 respuestas sobre compromiso son favorables. Donde más puedes mover la aguja es Tema recognition.',
        );
    });

    it('leaves out where to act without priorities, and says nothing without an index', () => {
        expect(resultsReading(71, [])).toBe(
            '7 de cada 10 respuestas sobre compromiso son favorables.',
        );
        expect(resultsReading(null, [])).toBeNull();
    });
});

describe('topicOrder', () => {
    it('puts the prioritized themes first, in their order, and folds the rest', () => {
        const order = topicOrder(
            [driver('a'), driver('b'), driver('c'), driver('d')],
            [priority('c', 'high'), priority('a', 'medium')],
        );

        expect(order.main.map((one) => one.driver.key)).toEqual(['c', 'a']);
        expect(order.main.map((one) => one.priority?.levelLabel)).toEqual([
            'Alta',
            'Media',
        ]);
        expect(order.rest.map((one) => one.driver.key)).toEqual(['b', 'd']);
    });

    it('shows every theme when there are no priorities', () => {
        const order = topicOrder([driver('a'), driver('b')], []);

        expect(order.main.map((one) => one.driver.key)).toEqual(['a', 'b']);
        expect(order.rest).toEqual([]);
    });

    it('ignores a priority of a theme the survey did not ask', () => {
        expect(
            topicOrder([driver('a')], [priority('z', 'high')]).main.map(
                (one) => one.driver.key,
            ),
        ).toEqual(['a']);
    });
});

describe('mapColumns', () => {
    it('takes the first five themes in the order of action', () => {
        expect(
            mapColumns(
                ['a', 'b', 'c', 'd', 'e', 'f'].map((key) => driver(key)),
                [priority('f', 'high')],
            ).map((one) => one.key),
        ).toEqual(['f', 'a', 'b', 'c', 'd']);
    });
});

describe('tierOf', () => {
    it('puts a figure in one of three tiers of one hue, and none when hidden', () => {
        expect(tierOf(49)).toBe('low');
        expect(tierOf(50)).toBe('mid');
        expect(tierOf(69)).toBe('mid');
        expect(tierOf(70)).toBe('high');
        expect(tierOf(null)).toBeNull();
    });
});

describe('subtractionText', () => {
    it('shows how the index is calculated when the rounded shares add up', () => {
        expect(
            subtractionText(
                { detractors: 46, passives: 35, promoters: 19 },
                -27,
            ),
        ).toBe('Se calcula restando: 19 − 46 = −27.');
    });

    it('says nothing when rounding would make the subtraction not match', () => {
        expect(
            subtractionText(
                { detractors: 36, passives: 40, promoters: 24 },
                -13,
            ),
        ).toBeNull();
        expect(subtractionText(null, null)).toBeNull();
    });
});

const detail = (key: string, favorable: number | null) => ({
    key,
    text: key,
    shown: favorable !== null,
    answered: favorable === null ? null : 40,
    favorable,
    neutral: null,
    unfavorable: null,
    distribution: null,
    delta: null,
});

describe('sectionScore', () => {
    it('takes the score of the theme, or the simple average of its questions when it has none', () => {
        expect(sectionScore({ score: 63, items: [detail('a', 10)] })).toBe(63);
        expect(
            sectionScore({
                score: null,
                items: [detail('a', 31), detail('b', 36)],
            }),
        ).toBe(34);
    });

    it('has none when a question is hidden or there are none', () => {
        expect(
            sectionScore({
                score: null,
                items: [detail('a', 31), detail('b', null)],
            }),
        ).toBeNull();
        expect(sectionScore({ score: null, items: [] })).toBeNull();
    });
});

describe('lowestFirst', () => {
    it('orders the questions from the least favorable, the hidden ones last', () => {
        expect(
            lowestFirst([
                detail('high', 52),
                detail('hidden', null),
                detail('low', 43),
            ]).map((item) => item.key),
        ).toEqual(['low', 'high', 'hidden']);
    });
});

describe('closedText', () => {
    it('says the day it closed, and nothing while open', () => {
        expect(closedText('2026-06-22')).toBe('Cerró el 22 de junio de 2026');
        expect(closedText(null)).toBeNull();
    });
});

describe('participationText', () => {
    it('says how many answered of how many and the share', () => {
        expect(
            participationText({ invited: 212, responses: 168, percent: 79 }),
        ).toBe('168 de 212 contestaron · 79 %');
    });
});

describe('mostMentions', () => {
    it('takes the most mentioned theme of both lists, and one without themes', () => {
        expect(
            mostMentions({
                valued: [{ theme: 'a', count: 31 }],
                change: [{ theme: 'b', count: 27 }],
            }),
        ).toBe(31);
        expect(mostMentions({ valued: [], change: [] })).toBe(1);
    });
});

describe('the minimum per group in the texts of Clima y pulso', () => {
    it('promises on the home the minimum of the next survey, and with none promises no hiding', () => {
        expect(anonymityText(5)).toBe(
            'Respuestas anónimas · resultados por grupos de 5 o más',
        );
        expect(anonymityText(3)).toBe(
            'Respuestas anónimas · resultados por grupos de 3 o más',
        );
        expect(anonymityText(1)).toBe(
            'Respuestas anónimas · sin mínimo por grupo',
        );
    });

    it('says why no question is ranked: under the minimum, or with none that nothing was answered', () => {
        expect(hiddenQuestionsText(5)).toBe(
            'Las preguntas con menos de 5 respuestas no se muestran.',
        );
        expect(hiddenQuestionsText(1)).toBe(
            'Ninguna pregunta recibió respuestas.',
        );
    });

    it('tells whoever answers, in usted, the minimum the survey promised, or warns that there is none', () => {
        expect(surveyPrivacyText(5)).toBe(
            'El sistema no guarda quién contestó qué y solo muestra resultados de grupos de 5 personas o más.',
        );
        expect(surveyPrivacyText(1)).toBe(
            'El sistema no guarda quién contestó qué. Su empresa no fijó un mínimo de personas por grupo: el resultado de un grupo muy pequeño podría permitir identificar sus respuestas.',
        );
    });
});

describe('hasProtectedScore', () => {
    const group = (scores: Record<string, number | null>): EngagementGroup => ({
        key: 'g',
        name: 'Ventas',
        responses: 8,
        index: null,
        vsCompany: null,
        recommendation: { shown: false, index: null, bands: null },
        drivers: Object.entries(scores).map(([key, score]) => ({
            key,
            label: key,
            descriptive: false,
            favorable: score,
            score,
            vsCompany: null,
        })),
        strengths: [],
        opportunities: [],
    });

    it('says whether a group shown has a theme of the map protected', () => {
        const columns = [driver('clarity'), driver('growth')];

        expect(
            hasProtectedScore([group({ clarity: 70, growth: 50 })], columns),
        ).toBe(false);
        expect(
            hasProtectedScore([group({ clarity: 70, growth: null })], columns),
        ).toBe(true);
        expect(
            hasProtectedScore(
                [group({ clarity: 70, growth: 50, other: null })],
                columns,
            ),
        ).toBe(false);
        expect(hasProtectedScore([], columns)).toBe(false);
    });
});
