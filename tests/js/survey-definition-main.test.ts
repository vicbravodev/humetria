import { readFileSync } from 'node:fs';
import { describe, expect, it } from 'vite-plus/test';

import { mainQuestion, parseDefinition } from '@/lib/survey-definition';
import type { SurveyDefinition } from '@/lib/survey-definition';

/** A valid fixture of tests/Fixtures/surveys/definitions, read as the builder reads it. */
function parsed(name: string): SurveyDefinition {
    const raw: unknown = JSON.parse(
        readFileSync(
            new URL(
                `../Fixtures/surveys/definitions/valid/${name}.json`,
                import.meta.url,
            ),
            'utf8',
        ),
    );
    const definition =
        typeof raw === 'object' && raw !== null && 'definition' in raw
            ? raw.definition
            : null;
    const result = parseDefinition(definition, 'anonymous');
    if (!result.ok) {
        throw new Error(`${name} does not parse`);
    }

    return result.value;
}

describe('mainQuestion', () => {
    it('takes the first recommendation unless one is chosen, and none without either', () => {
        expect(
            mainQuestion(parsed('main-default-recommend-goal-floor'))?.key,
        ).toBe('q_nps00001');
        expect(mainQuestion(parsed('main-recommend-goal-ceiling'))?.key).toBe(
            'q_nps00002',
        );
        expect(mainQuestion(parsed('main-matrix-goal-ceiling'))?.key).toBe(
            'q_matrix01',
        );
        expect(mainQuestion(parsed('required-field'))).toBeNull();
    });
});
