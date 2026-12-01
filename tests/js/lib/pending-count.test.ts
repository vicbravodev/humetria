import { describe, expect, it } from 'vite-plus/test';

import { heldPending } from '@/lib/pending-count';

const ana = { user: 1, tenant: 'acme' };
const held = (count: number | null, user = 1, tenant = 'acme') => ({
    user,
    tenant,
    count,
});

describe('heldPending', () => {
    it('shows the count that arrived after the page', () => {
        expect(heldPending({ count: 4 }, ana, null)).toEqual(held(4));
    });

    it('shows none when no tool sends the person anything', () => {
        expect(heldPending(null, ana, held(4))).toEqual(held(null));
    });

    it('keeps the last count of the company while the next one is on its way, so the entry does not blink on each visit', () => {
        expect(heldPending(undefined, ana, held(4))).toEqual(held(4));
    });

    it('shows none before the first count arrives, so whoever has no inbox never sees it flash', () => {
        expect(heldPending(undefined, ana, null)).toBeNull();
    });

    it('never carries the count of one company into another', () => {
        expect(
            heldPending(undefined, { user: 1, tenant: 'globex' }, held(4)),
        ).toBeNull();
    });

    it('never shows one person the count of another in the same company', () => {
        expect(
            heldPending(undefined, { user: 2, tenant: 'acme' }, held(4)),
        ).toBeNull();
    });

    it('shows none outside a company', () => {
        expect(heldPending(undefined, null, held(4))).toBeNull();
    });
});
