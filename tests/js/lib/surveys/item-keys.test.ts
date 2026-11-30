import { describe, expect, it } from 'vite-plus/test';

import {
    fitKeys,
    startKeys,
    withKeyAdded,
    withoutKeyAt,
} from '@/lib/surveys/item-keys';

describe('the keys of the items of a list being edited', () => {
    it('starts with one key per item', () => {
        expect(startKeys(3)).toEqual({ keys: ['k0', 'k1', 'k2'], next: 3 });
    });

    it('keeps the keys of the items left when one in the middle goes', () => {
        expect(withoutKeyAt(startKeys(3), 3, 1).keys).toEqual(['k0', 'k2']);
    });

    it('adds a key never used before', () => {
        expect(withKeyAdded(startKeys(2), 2).keys).toEqual(['k0', 'k1', 'k2']);
    });

    it('fits the keys to a list changed from outside, keeping the ones it has', () => {
        expect(fitKeys(startKeys(2), 2).keys).toEqual(['k0', 'k1']);
        expect(fitKeys(startKeys(2), 4).keys).toEqual(['k0', 'k1', 'k2', 'k3']);
        expect(fitKeys(startKeys(3), 1).keys).toEqual(['k0']);
    });

    it('never repeats a key across takings away and lists made longer from outside', () => {
        // Three options; take the last away, discard (three again), take the last away, discard.
        let state = startKeys(3);
        state = withoutKeyAt(state, 3, 2);
        state = withoutKeyAt(state, 3, 2);
        const shown = fitKeys(state, 3).keys;

        expect(new Set(shown).size).toBe(3);
    });
});
