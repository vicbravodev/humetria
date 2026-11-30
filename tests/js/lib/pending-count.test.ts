import { describe, expect, it } from 'vite-plus/test';

import { heldPending } from '@/lib/pending-count';

describe('heldPending', () => {
    it('shows the count that arrived after the page', () => {
        expect(heldPending({ count: 4 }, 'acme', null)).toEqual({
            tenant: 'acme',
            count: 4,
        });
    });

    it('shows none when no tool sends the person anything', () => {
        expect(heldPending(null, 'acme', { tenant: 'acme', count: 4 })).toEqual(
            { tenant: 'acme', count: null },
        );
    });

    it('keeps the last count of the company while the next one is on its way, so the entry does not blink on each visit', () => {
        expect(
            heldPending(undefined, 'acme', { tenant: 'acme', count: 4 }),
        ).toEqual({ tenant: 'acme', count: 4 });
    });

    it('shows none before the first count arrives, so whoever has no inbox never sees it flash', () => {
        expect(heldPending(undefined, 'acme', null)).toBeNull();
    });

    it('never carries the count of one company into another', () => {
        expect(
            heldPending(undefined, 'globex', { tenant: 'acme', count: 4 }),
        ).toBeNull();
    });

    it('shows none outside a company', () => {
        expect(
            heldPending(undefined, null, { tenant: 'acme', count: 4 }),
        ).toBeNull();
    });
});
