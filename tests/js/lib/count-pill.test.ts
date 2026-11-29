import { describe, expect, it } from 'vite-plus/test';

import { countPill } from '@/lib/count-pill';

describe('countPill', () => {
    it('draws one digit as a 20 px circle, as wide as it is tall', () => {
        expect(countPill(0)).toBe('size-5 shrink-0 rounded-full text-center');
        expect(countPill(7)).toBe('size-5 shrink-0 rounded-full text-center');
    });

    it('draws two or more digits as a 20 px pill whose text adds the strip its round ends hide', () => {
        expect(countPill(10)).toBe('pill-5 shrink-0 pill-pad-1.75');
        expect(countPill(128)).toBe('pill-5 shrink-0 pill-pad-1.75');
    });
});
