import { describe, expect, it } from 'vite-plus/test';

import { fitKeys, withoutKeyAt } from '@/lib/surveys/item-keys';

describe('the keys of the items of a list being edited', () => {
    it('keeps the keys of the items left when one in the middle goes', () => {
        expect(withoutKeyAt(['a', 'b', 'c'], 1)).toEqual(['a', 'c']);
    });

    it('fits the keys to a list changed from outside, keeping the ones it has', () => {
        let next = 0;
        const make = () => `n${next++}`;

        expect(fitKeys(['a', 'b'], 2, make)).toEqual(['a', 'b']);
        expect(fitKeys(['a', 'b'], 4, make)).toEqual(['a', 'b', 'n0', 'n1']);
        expect(fitKeys(['a', 'b', 'c'], 1, make)).toEqual(['a']);
    });
});
