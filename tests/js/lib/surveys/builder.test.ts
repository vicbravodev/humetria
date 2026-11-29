import { describe, expect, it } from 'vite-plus/test';

import type { SurveyDefinition } from '@/lib/survey-definition';
import {
    addField,
    addQuestion,
    addSection,
    blankQuestion,
    duplicateQuestion,
    moveQuestion,
    moveSection,
    questionNumbers,
    removeField,
    removeQuestion,
    removeSection,
    renameOption,
    ruleCandidates,
    setRule,
    updateField,
    updateQuestion,
    updateSection,
} from '@/lib/surveys/builder';

function definition(): SurveyDefinition {
    return {
        sections: [
            {
                key: 's_first001',
                title: 'El curso',
                visibleWhen: null,
                questions: [
                    {
                        key: 'q_useful01',
                        type: 'yes_no',
                        title: '¿Le fue útil?',
                        required: true,
                    },
                    {
                        key: 'q_teacher1',
                        type: 'single_choice',
                        title: '¿Tomaría otro curso con este instructor?',
                        required: true,
                        options: ['Sí', 'Tal vez', 'No'],
                        allowOther: false,
                    },
                ],
            },
            {
                key: 's_second01',
                title: 'Lo que cambiaría',
                visibleWhen: { questionKey: 'q_teacher1', equals: 'No' },
                questions: [
                    {
                        key: 'q_change01',
                        type: 'long_text',
                        title: '¿Qué cambiaría?',
                        required: false,
                    },
                ],
            },
        ],
        fields: [{ key: 'f_course01', label: 'Curso' }],
    };
}

const keysOf = (value: SurveyDefinition) =>
    value.sections.map((section) =>
        section.questions.map((question) => question.key),
    );

describe('a blank question', () => {
    it('starts each type with what it needs, never required when it asks nothing', () => {
        expect(blankQuestion('single_choice', 'q_aaaaaaaa')).toEqual({
            key: 'q_aaaaaaaa',
            type: 'single_choice',
            title: '',
            required: false,
            options: ['Opción 1', 'Opción 2'],
            allowOther: false,
        });
        expect(blankQuestion('matrix', 'q_aaaaaaaa')).toMatchObject({
            rows: ['Afirmación 1', 'Afirmación 2'],
            scaleLabels: ['Nada de acuerdo', 'Muy de acuerdo'],
        });
        expect(blankQuestion('scale', 'q_aaaaaaaa')).toMatchObject({
            scaleLabels: ['Nada de acuerdo', 'Muy de acuerdo'],
        });
        expect(blankQuestion('info', 'q_aaaaaaaa')).toEqual({
            key: 'q_aaaaaaaa',
            type: 'info',
            title: '',
            required: false,
        });
    });
});

describe('adding', () => {
    it('adds a question with a new key at the end of the last section', () => {
        const added = addQuestion(definition(), 'scale');
        const last = added.sections[1]?.questions[1];

        expect(last?.type).toBe('scale');
        expect(last?.key).toMatch(/^q_[a-z0-9]{8}$/);
    });

    it('opens a first section for the first question', () => {
        const added = addQuestion({ sections: [], fields: [] }, 'yes_no');

        expect(added.sections).toHaveLength(1);
        expect(added.sections[0]?.key).toMatch(/^s_[a-z0-9]{8}$/);
        expect(added.sections[0]?.title).toBe('Sección 1');
        expect(added.sections[0]?.questions[0]?.type).toBe('yes_no');
    });

    it('adds a section and a field with new keys', () => {
        const added = addField(addSection(definition()));

        expect(added.sections[2]).toMatchObject({
            title: 'Sección 3',
            visibleWhen: null,
            questions: [],
        });
        expect(added.fields[1]?.key).toMatch(/^f_[a-z0-9]{8}$/);
        expect(added.fields[1]?.label).toBe('');
    });
});

describe('moving and duplicating', () => {
    it('moves a question within its section and across to the next one', () => {
        expect(keysOf(moveQuestion(definition(), 'q_teacher1', -1))).toEqual([
            ['q_teacher1', 'q_useful01'],
            ['q_change01'],
        ]);
        expect(keysOf(moveQuestion(definition(), 'q_change01', -1))).toEqual([
            ['q_useful01', 'q_teacher1', 'q_change01'],
            [],
        ]);
        expect(keysOf(moveQuestion(definition(), 'q_useful01', -1))).toEqual(
            keysOf(definition()),
        );
    });

    it('drops a rule whose question no longer comes before its section', () => {
        const moved = moveQuestion(
            moveQuestion(definition(), 'q_teacher1', 1),
            'q_teacher1',
            1,
        );

        expect(moved.sections[1]?.visibleWhen).toBeNull();
    });

    it('moves a section and drops the rules that no longer hold', () => {
        const moved = moveSection(definition(), 's_second01', -1);

        expect(moved.sections.map((section) => section.key)).toEqual([
            's_second01',
            's_first001',
        ]);
        expect(moved.sections[0]?.visibleWhen).toBeNull();
    });

    it('duplicates a question right after it, with a new key', () => {
        const copied = duplicateQuestion(definition(), 'q_useful01');
        const [original, copy] = copied.sections[0]?.questions ?? [];

        expect(copy?.title).toBe(original?.title);
        expect(copy?.key).not.toBe(original?.key);
        expect(copied.sections[0]?.questions).toHaveLength(3);
    });
});

describe('editing', () => {
    it('changes a question, a section and a field by key', () => {
        const edited = updateField(
            updateSection(
                updateQuestion(definition(), 'q_change01', (question) => ({
                    ...question,
                    required: true,
                })),
                's_first001',
                { title: 'Sobre el curso' },
            ),
            'f_course01',
            'Nombre del curso',
        );

        expect(edited.sections[1]?.questions[0]?.required).toBe(true);
        expect(edited.sections[0]?.title).toBe('Sobre el curso');
        expect(edited.fields[0]?.label).toBe('Nombre del curso');
    });

    it('takes a renamed option into the rule that waits for it', () => {
        const renamed = renameOption(
            definition(),
            { questionKey: 'q_teacher1', index: 2 },
            'Nunca',
        );

        expect(renamed.sections[0]?.questions[1]).toMatchObject({
            options: ['Sí', 'Tal vez', 'Nunca'],
        });
        expect(renamed.sections[1]?.visibleWhen).toEqual({
            questionKey: 'q_teacher1',
            equals: 'Nunca',
        });
    });

    it('drops the rule of an option taken away', () => {
        const edited = updateQuestion(definition(), 'q_teacher1', (question) =>
            question.type === 'single_choice'
                ? { ...question, options: ['Sí', 'Tal vez'] }
                : question,
        );

        expect(edited.sections[1]?.visibleWhen).toBeNull();
    });
});

describe('taking away', () => {
    it('takes away a question and the rule that used it', () => {
        const removed = removeQuestion(definition(), 'q_teacher1');

        expect(keysOf(removed)).toEqual([['q_useful01'], ['q_change01']]);
        expect(removed.sections[1]?.visibleWhen).toBeNull();
    });

    it('takes away a section and a field', () => {
        expect(
            removeSection(definition(), 's_first001').sections.map(
                (section) => section.key,
            ),
        ).toEqual(['s_second01']);
        expect(removeField(definition(), 'f_course01').fields).toEqual([]);
    });
});

describe('rules', () => {
    it('offers the single-choice and yes/no questions of earlier sections', () => {
        expect(
            ruleCandidates(definition(), 's_second01').map((q) => q.key),
        ).toEqual(['q_useful01', 'q_teacher1']);
        expect(ruleCandidates(definition(), 's_first001')).toEqual([]);
    });

    it('sets and clears a rule', () => {
        const set = setRule(definition(), 's_second01', {
            questionKey: 'q_useful01',
            equals: 'no',
        });

        expect(set.sections[1]?.visibleWhen).toEqual({
            questionKey: 'q_useful01',
            equals: 'no',
        });
        expect(
            setRule(set, 's_second01', null).sections[1]?.visibleWhen,
        ).toBeNull();
    });
});

describe('numbering', () => {
    it('numbers the questions across sections, and not the blocks of text', () => {
        const withBlock = addQuestion(definition(), 'info');
        const block = withBlock.sections[1]?.questions[1]?.key ?? '';

        expect(questionNumbers(withBlock)).toEqual({
            q_useful01: 1,
            q_teacher1: 2,
            q_change01: 3,
            [block]: null,
        });
    });
});
