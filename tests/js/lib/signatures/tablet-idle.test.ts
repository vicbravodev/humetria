import { describe, expect, it } from 'vitest';
import { idleDeadline } from '@/lib/signatures/tablet-idle';

describe('idleDeadline', () => {
    it('keeps the tablet open until the whole idle time went by without a touch', () => {
        expect(idleDeadline(1_000, 60_999, 60_000)).toBe(false);
    });

    it('closes it the moment the idle time is over', () => {
        expect(idleDeadline(1_000, 61_000, 60_000)).toBe(true);
        expect(idleDeadline(1_000, 90_000, 60_000)).toBe(true);
    });

    it('counts from the last touch: 59 999 ms after it is still open, 60 000 is closed', () => {
        expect(idleDeadline(0, 59_999, 60_000)).toBe(false);
        expect(idleDeadline(0, 60_000, 60_000)).toBe(true);
    });
});
