import { describe, expect, it } from 'vitest';
import { freshStep } from '@/lib/attendance/punch-offline';

describe('freshStep', () => {
    it('keeps what the phone knew under 16 hours and up to 5 minutes ahead of its clock, for the card of the day (board 4)', () => {
        const last = { next: ['break_start', 'end'], hadBreak: false, at: 0 };

        expect(freshStep(last, 16 * 3_600_000 - 1)).toBe(last);
        expect(freshStep(last, 16 * 3_600_000)).toBeNull();
        expect(freshStep(last, -5 * 60_000)).toBe(last);
        expect(freshStep(last, -5 * 60_000 - 1)).toBeNull();
        expect(freshStep(null, 0)).toBeNull();
    });
});
