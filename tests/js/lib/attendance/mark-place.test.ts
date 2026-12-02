import { describe, expect, it } from 'vitest';
import { markEvidence, zoneTally } from '@/lib/attendance/person';
import type { PersonMark } from '@/types';

const mark = (location: PersonMark['location']): PersonMark => ({
    id: 'm1',
    type: 'start',
    time: '08:00',
    nextDay: false,
    corrected: false,
    reason: null,
    evidence: 'strong',
    offline: false,
    review: null,
    qr: 'read',
    location,
    key: 'passkey',
});

describe('a position never taken or erased (criterios 3.3.1 and 7.2)', () => {
    it('is not counted against the zone: neither missing nor out of it', () => {
        expect(
            zoneTally([mark('in_zone'), mark('not_asked'), mark('erased')]),
        ).toEqual({ met: 1, of: 1 });
        expect(zoneTally([mark('not_asked')])).toEqual({
            met: 0,
            of: 0,
            state: 'not_required',
        });
    });

    it('says the position was erased when nothing else is left to say', () => {
        expect(zoneTally([mark('erased'), mark('not_asked')])).toEqual({
            met: 0,
            of: 0,
            state: 'erased',
        });
    });

    it('says it in words', () => {
        expect(markEvidence(mark('not_asked')).place).toBe('No se pide');
        expect(markEvidence(mark('erased')).place).toBe(
            'Borrada al cumplir el plazo',
        );
    });
});
