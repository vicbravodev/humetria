import { describe, expect, it } from 'vite-plus/test';

import type { SurveyDefinition } from '@/lib/survey-definition';
import { addQuestion, removeQuestion } from '@/lib/surveys/builder';
import { edited } from '@/lib/surveys/builder-edit';
import {
    goalError,
    goalHint,
    goalRange,
    mainErrors,
    mainCandidates,
    setGoal,
    setMainQuestion,
} from '@/lib/surveys/builder-main';
import { definition } from './builder-fixture';

/** The fixture with a scale, a matrix and a recommendation after its questions. */
function withMeasures(): SurveyDefinition {
    return ['scale', 'matrix', 'recommend'].reduce(
        (current, type) =>
            type === 'scale' || type === 'matrix' || type === 'recommend'
                ? addQuestion(current, type)
                : current,
        definition(),
    );
}

function keyOf(d: SurveyDefinition, type: string): string {
    return (
        d.sections
            .flatMap((section) => section.questions)
            .find((question) => question.type === type)?.key ?? ''
    );
}

describe('the main question in the builder', () => {
    it('offers only the recommendations, scales and matrices, numbered as the survey shows them', () => {
        const d = withMeasures();

        expect(mainCandidates(d)).toEqual([
            { key: keyOf(d, 'scale'), number: 4, title: '', type: 'scale' },
            { key: keyOf(d, 'matrix'), number: 5, title: '', type: 'matrix' },
            {
                key: keyOf(d, 'recommend'),
                number: 6,
                title: '',
                type: 'recommend',
            },
        ]);
    });

    it('chooses a main question and its goal, and goes back to the first recommendation', () => {
        const d = withMeasures();
        const chosen = setGoal(setMainQuestion(d, keyOf(d, 'scale')), 80);

        expect(chosen.mainQuestionKey).toBe(keyOf(d, 'scale'));
        expect(chosen.goal).toBe(80);
        expect(setMainQuestion(chosen, null).mainQuestionKey).toBeNull();
        expect(setGoal(chosen, null).goal).toBeNull();
    });

    it('gives the range of the goal of each kind of main question', () => {
        const d = withMeasures();

        expect(goalRange(d)).toEqual({ min: -100, max: 100, index: true });
        expect(goalRange(setMainQuestion(d, keyOf(d, 'matrix')))).toEqual({
            min: 0,
            max: 100,
            index: false,
        });
        expect(goalRange(definition())).toBeNull();
    });

    it('forgets the main question and its goal when that question goes away', () => {
        const d = withMeasures();
        const start = {
            definition: setGoal(setMainQuestion(d, keyOf(d, 'matrix')), 70),
            dropped: {},
        };

        const after = edited(start, (current) =>
            removeQuestion(current, keyOf(d, 'matrix')),
        );

        expect(after.definition.mainQuestionKey).toBeNull();
        expect(after.definition.goal).toBeNull();
    });

    it('forgets the goal when no recommendation is left to be the main question by default', () => {
        const d = withMeasures();
        const start = { definition: setGoal(d, 40), dropped: {} };

        expect(
            edited(start, (current) =>
                removeQuestion(current, keyOf(d, 'scale')),
            ).definition.goal,
        ).toBe(40);
        expect(
            edited(start, (current) =>
                removeQuestion(current, keyOf(d, 'recommend')),
            ).definition.goal,
        ).toBeNull();
    });

    it('clears a goal the new main question cannot take, and keeps one it can', () => {
        const d = withMeasures();
        const index = { definition: setGoal(d, -40), dropped: {} };
        const both = { definition: setGoal(d, 60), dropped: {} };
        const toScale = (current: SurveyDefinition) =>
            setMainQuestion(current, keyOf(d, 'scale'));

        expect(edited(index, toScale).definition.goal).toBeNull();
        expect(edited(both, toScale).definition.goal).toBe(60);
        expect(
            edited(
                { definition: setGoal(toScale(d), 0), dropped: {} },
                (current) => setMainQuestion(current, null),
            ).definition.goal,
        ).toBe(0);
    });
});

describe('the goal in the builder', () => {
    it('keeps a goal typed out of range, with its error, while the main question stays the same', () => {
        const d = withMeasures();
        const typed = edited({ definition: d, dropped: {} }, (current) =>
            setGoal(current, 150),
        ).definition;
        const scale = setMainQuestion(d, keyOf(d, 'scale'));

        expect(typed.goal).toBe(150);
        expect(goalError(typed)).toBe('La meta del índice va de -100 a 100.');
        expect(goalError(setGoal(scale, -1))).toBe(
            'La meta va de 0 a 100 % favorable.',
        );
        expect(goalError(setGoal(scale, 100))).toBeNull();
        expect(goalError(setGoal(d, -100))).toBeNull();
        expect(goalError(d)).toBeNull();
    });

    it('says the range of the goal, or why there is none, and its errors once each', () => {
        const d = withMeasures();
        const typed = setGoal(d, 150);

        expect(goalHint(d)).toBe(
            'La meta del índice de recomendación va de -100 a 100.',
        );
        expect(goalHint(setMainQuestion(d, keyOf(d, 'matrix')))).toBe(
            'La meta es el % favorable (4 y 5), de 0 a 100.',
        );
        expect(goalHint(definition())).toBe(
            'Agrega una pregunta de recomendación, escala o matriz para tener indicador principal.',
        );
        expect(
            mainErrors(typed, ['La meta del índice va de -100 a 100.']),
        ).toEqual(['La meta del índice va de -100 a 100.']);
        expect(mainErrors(d, undefined)).toEqual([]);
    });
});
