import { describe, expect, it } from 'vite-plus/test';

import { addQuestion, moveSection } from '@/lib/surveys/builder';
import { edited } from '@/lib/surveys/builder-edit';
import { definition } from './builder-fixture';

describe('a change of the builder', () => {
    it('starts from the state it is given, so two changes in a row keep both', () => {
        const start = { definition: definition(), dropped: {} };

        const twice = [
            (d: typeof start.definition) => addQuestion(d, 'yes_no'),
            (d: typeof start.definition) => addQuestion(d, 'scale'),
        ].reduce(edited, start);

        expect(
            twice.definition.sections[1]?.questions.map((q) => q.type),
        ).toEqual(['long_text', 'yes_no', 'scale']);
    });

    it('tells the rules that change took away, against the definition before it', () => {
        const moved = edited({ definition: definition(), dropped: {} }, (d) =>
            moveSection(d, 's_second01', -1),
        );

        expect(Object.keys(moved.dropped)).toEqual(['s_second01']);
        expect(edited(moved, (d) => addQuestion(d, 'yes_no')).dropped).toEqual(
            {},
        );
    });
});
