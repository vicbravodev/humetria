import { readFileSync } from 'node:fs';
import { describe, expect, it } from 'vite-plus/test';

import { OTHER } from '@/lib/survey-answers';
import { parseDefinition } from '@/lib/survey-definition';
import type { SurveyDefinition } from '@/lib/survey-definition';
import { keptAnswers, readKeptAnswers } from '@/lib/survey-kept-answers';

/*
 * What of a personal link's answers waits on the person's phone: what they marked, never what they wrote, and back from the
 * device only what this survey could have written there.
 */
function training(): SurveyDefinition {
    const raw: unknown = JSON.parse(
        readFileSync(
            new URL(
                '../Fixtures/surveys/definitions/valid/anonymous-training.json',
                import.meta.url,
            ),
            'utf8',
        ),
    );
    const parsed = parseDefinition(
        typeof raw === 'object' && raw !== null
            ? Reflect.get(raw, 'definition')
            : null,
        'anonymous',
    );
    if (!parsed.ok) {
        throw new Error('The fixture does not parse.');
    }

    return parsed.value;
}

describe('keptAnswers', () => {
    it('keeps what was marked and never what was written', () => {
        expect(
            keptAnswers(training(), {
                q_complete: 'yes',
                q_format01: OTHER,
                q_clarity1: 4,
                q_matrix01: [5, null],
                q_tools001: ['Video', 'Chat'],
                q_short001: 'ZZ-corto',
                q_long0001: 'ZZ-largo',
            }),
        ).toEqual({
            q_complete: 'yes',
            q_format01: OTHER,
            q_clarity1: 4,
            q_matrix01: [5, null],
            q_tools001: ['Video', 'Chat'],
        });
    });
});

describe('readKeptAnswers', () => {
    it('reads back what was kept', () => {
        expect(
            readKeptAnswers(
                JSON.stringify({ q_complete: 'no', q_matrix01: [3, 4] }),
                training(),
            ),
        ).toEqual({ q_complete: 'no', q_matrix01: [3, 4] });
    });

    it('drops texts, questions this survey lacks and values of no answer shape', () => {
        expect(
            readKeptAnswers(
                JSON.stringify({
                    q_complete: 'no',
                    q_long0001: 'ZZ-largo',
                    q_missing1: 'yes',
                    q_clarity1: { other: 'x' },
                    q_tools001: ['Video', 3],
                    q_matrix01: [true],
                }),
                training(),
            ),
        ).toEqual({ q_complete: 'no' });
    });

    it.each([null, '', 'no es json', '[1,2]', '"texto"', 'null'])(
        'reads nothing from %j',
        (text) => {
            expect(readKeptAnswers(text, training())).toEqual({});
        },
    );
});
