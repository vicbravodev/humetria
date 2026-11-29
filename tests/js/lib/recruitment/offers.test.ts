import { describe, expect, it } from 'vite-plus/test';

import { IN_PLAY, OFFER_STATUS, offerQuery } from '@/lib/recruitment/offers';

describe('offerQuery', () => {
    it('leaves out the default tab and an empty search', () => {
        expect(offerQuery({ q: '', tab: 'all' })).toEqual({});
        expect(offerQuery({ q: 'Abril', tab: 'pending' })).toEqual({
            q: 'Abril',
            tab: 'pending',
        });
    });
});

describe('the states of an offer', () => {
    it('names every state and says which are still in play', () => {
        expect(OFFER_STATUS.pending_approval).toEqual({
            label: 'Por aprobar',
            variant: 'warning',
        });
        expect(OFFER_STATUS.superseded.label).toBe('Reemplazada');
        expect(IN_PLAY).toEqual([
            'draft',
            'pending_approval',
            'approved',
            'sent',
        ]);
    });
});
