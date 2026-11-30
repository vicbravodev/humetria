import { describe, expect, it } from 'vite-plus/test';

import {
    droppedRules,
    moveSection,
    removeQuestion,
    removeSection,
    setRule,
    updateQuestion,
} from '@/lib/surveys/builder';
import { definition } from './builder-fixture';

describe('the rules an edit takes away', () => {
    it('says which rule went and why', () => {
        const before = definition();

        expect(
            droppedRules(before, moveSection(before, 's_second01', -1)),
        ).toEqual({
            s_second01:
                'Se quitó la regla de la sección 1 porque su pregunta ya no está en una sección anterior.',
        });
        expect(
            droppedRules(before, removeQuestion(before, 'q_teacher1')),
        ).toEqual({
            s_second01:
                'Se quitó la regla de la sección 2 porque se quitó la pregunta que usaba.',
        });
        expect(
            droppedRules(
                before,
                updateQuestion(before, 'q_teacher1', (question) =>
                    question.type === 'single_choice'
                        ? { ...question, options: ['Sí', 'Tal vez'] }
                        : question,
                ),
            ),
        ).toEqual({
            s_second01:
                'Se quitó la regla de la sección 2 porque ya no existe la respuesta que esperaba.',
        });
    });

    it('says nothing of a rule the person took away, nor of a section taken away', () => {
        const before = definition();

        expect(
            droppedRules(before, setRule(before, 's_second01', null)),
        ).toEqual({});
        expect(
            droppedRules(before, removeSection(before, 's_second01')),
        ).toEqual({});
    });
});
