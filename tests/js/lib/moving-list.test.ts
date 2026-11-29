import { describe, expect, it } from 'vite-plus/test';

import { neighborAfterLeaving } from '@/lib/moving-list';

describe('neighborAfterLeaving', () => {
    it('hands the focus to the item that took the place of the one that left', () => {
        expect(neighborAfterLeaving(['a', 'b', 'c'], ['a', 'c'], 'b')).toBe(
            'c',
        );
    });

    it('goes to the one above when the last one leaves, skipping others that left with it', () => {
        expect(neighborAfterLeaving(['a', 'b', 'c'], ['a'], 'c')).toBe('a');
        expect(
            neighborAfterLeaving(['a', 'b', 'c', 'd'], ['a', 'd'], 'b'),
        ).toBe('d');
        expect(neighborAfterLeaving(['a', 'b', 'c'], ['a'], 'b')).toBe('a');
    });

    it('has no neighbor when the list is left empty', () => {
        expect(neighborAfterLeaving(['a'], [], 'a')).toBeNull();
    });
});
