import { readFileSync } from 'node:fs';
import { describe, expect, it } from 'vite-plus/test';

import {
    answerPayload,
    OTHER,
    questionNumbers,
    REQUIRED,
    sectionIssues,
} from '@/lib/survey-answers';
import type { Answers } from '@/lib/survey-answers';
import { parseDefinition } from '@/lib/survey-definition';
import type { SurveyDefinition, SurveyMode } from '@/lib/survey-definition';

/*
 * What a person answered on the survey screens, turned into what the server checks (App\Modules\Surveys\Support\AnswerSheet):
 * real numbers, «Otra» as {other: text}, nothing for a hidden section or a blank answer.
 */
function fixture(name: string, mode: SurveyMode): SurveyDefinition {
    const raw: unknown = JSON.parse(
        readFileSync(
            new URL(
                `../Fixtures/surveys/definitions/valid/${name}.json`,
                import.meta.url,
            ),
            'utf8',
        ),
    );
    const parsed = parseDefinition(
        typeof raw === 'object' && raw !== null
            ? Reflect.get(raw, 'definition')
            : null,
        mode,
    );
    if (!parsed.ok) {
        throw new Error(`The fixture ${name} does not parse.`);
    }

    return parsed.value;
}

const training = fixture('anonymous-training', 'anonymous');
const extras = fixture('identified-every-extra', 'identified');

function section(definition: SurveyDefinition, key: string) {
    const found = definition.sections.find((each) => each.key === key);
    if (found === undefined) {
        throw new Error(`No section ${key}.`);
    }

    return found;
}

describe('answerPayload', () => {
    it('sends real numbers, the choices and the texts of the visible sections', () => {
        const answers: Answers = {
            q_complete: 'yes',
            q_format01: 'En línea',
            q_clarity1: 4,
            q_matrix01: [5, 3],
            q_nps00001: 0,
            q_tools001: ['Chat', 'Video'],
            q_short001: 'Más práctica',
        };

        expect(answerPayload(training, answers, {})).toEqual({
            q_complete: 'yes',
            q_format01: 'En línea',
            q_clarity1: 4,
            q_matrix01: [5, 3],
            q_nps00001: 0,
            q_tools001: ['Chat', 'Video'],
            q_short001: 'Más práctica',
        });
    });

    it('drops what was answered in a section a later answer hid', () => {
        const answers: Answers = {
            q_complete: 'no',
            q_format01: 'Presencial',
            q_clarity1: 4,
            q_tools001: ['Chat'],
        };

        expect(answerPayload(training, answers, {})).toEqual({
            q_complete: 'no',
            q_format01: 'Presencial',
        });
    });

    it('leaves out a blank text, an empty choice and a matrix with no row answered', () => {
        const answers: Answers = {
            q_complete: 'yes',
            q_format01: 'Presencial',
            q_matrix01: [null, null],
            q_long0001: '   ',
        };

        expect(answerPayload(training, answers, {})).toEqual({
            q_complete: 'yes',
            q_format01: 'Presencial',
        });
    });

    it('sends a half answered matrix, for the server to say what is missing', () => {
        const answers: Answers = { q_complete: 'yes', q_matrix01: [4, null] };

        expect(answerPayload(training, answers, {})).toMatchObject({
            q_matrix01: [4, null],
        });
    });

    it('sends «Otra» with its text, a number as a number and a date as typed', () => {
        const answers: Answers = {
            q_number01: '42.5',
            q_date0001: '2027-02-14',
            q_other001: OTHER,
            q_other002: ['Opción 2', OTHER],
        };

        expect(
            answerPayload(extras, answers, {
                q_other001: 'Almacén',
                q_other002: 'Mantenimiento',
            }),
        ).toEqual({
            q_number01: 42.5,
            q_date0001: '2027-02-14',
            q_other001: { other: 'Almacén' },
            q_other002: ['Opción 2', { other: 'Mantenimiento' }],
        });
    });

    it('sends a number that does not read as one as typed, for the server to refuse', () => {
        expect(answerPayload(extras, { q_number01: 'doce' }, {})).toMatchObject(
            { q_number01: 'doce' },
        );
    });
});

describe('sectionIssues', () => {
    it('names each required question left blank, and nothing else', () => {
        expect(
            sectionIssues(
                section(training, 's_intro001'),
                { q_complete: 'yes' },
                {},
            ),
        ).toEqual({ q_format01: REQUIRED });
    });

    it('asks for every statement of a matrix once one is answered', () => {
        expect(
            sectionIssues(
                section(training, 's_detail01'),
                { q_clarity1: 3, q_matrix01: [4, null], q_nps00001: 7 },
                {},
            ),
        ).toEqual({
            q_matrix01: 'Responda cada afirmación con un valor de 1 a 5.',
        });
    });

    it('asks for the text of «Otra», chosen alone or among others', () => {
        expect(
            sectionIssues(
                section(extras, 's_person01'),
                {
                    q_number01: '1',
                    q_other001: OTHER,
                    q_other002: [OTHER],
                },
                { q_other002: ' ' },
            ),
        ).toEqual({
            q_other001: 'Escriba su respuesta en «Otra».',
            q_other002: 'Escriba su respuesta en «Otra».',
        });
    });

    it('takes a complete section', () => {
        expect(
            sectionIssues(
                section(training, 's_intro001'),
                { q_complete: 'no', q_format01: 'Mixto' },
                {},
            ),
        ).toEqual({});
    });
});

describe('questionNumbers', () => {
    it('numbers the questions of a section after those shown before it, info blocks aside', () => {
        const shown = training.sections.filter((each) =>
            ['s_intro001', 's_closing1'].includes(each.key),
        );

        expect(questionNumbers(shown, 's_intro001')).toEqual({
            q_complete: 1,
            q_format01: 2,
        });
        expect(questionNumbers(shown, 's_closing1')).toEqual({
            q_short001: 3,
            q_long0001: 4,
        });
    });
});
