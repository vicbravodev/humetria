import { describe, expect, it } from 'vite-plus/test';

import {
    daySpan,
    misfitIndex,
    workedMinutes,
} from '@/lib/attendance/day-sequence';

/** «08:00» of the day, past 24 h on the next one. */
const at = (type: string, hours: number, minutes = 0) => ({
    type,
    at: hours * 60 + minutes,
});

// The same table as MarkSequenceTest, as a correction reads it.
describe('misfitIndex', () => {
    it('lets a day follow, and says nothing of an empty one', () => {
        expect(misfitIndex([])).toBeNull();
        expect(
            misfitIndex([
                at('start', 8),
                at('break_start', 12),
                at('break_end', 13),
                at('end', 17),
            ]),
        ).toBeNull();
    });

    it('closes a real day of 16 hours or more, and starts a new one after it', () => {
        expect(misfitIndex([at('start', 8), at('end', 32)])).toBeNull();
        expect(
            misfitIndex([
                at('start', 8),
                at('break_start', 25),
                at('break_end', 25, 30),
            ]),
        ).toBeNull();
        expect(misfitIndex([at('start', 8), at('start', 24)])).toBeNull();
    });

    it('gives the place of the first mark that does not follow', () => {
        expect(misfitIndex([at('start', 8), at('start', 23, 59)])).toBe(1);
        expect(misfitIndex([at('end', 8)])).toBe(0);
        expect(
            misfitIndex([at('start', 8), at('start', 24), at('start', 34)]),
        ).toBe(2);
        expect(
            misfitIndex([
                at('start', 8, 56),
                at('end', 6, 58),
                at('break_start', 12, 58),
            ]),
        ).toBe(2);
    });
});

describe('workedMinutes', () => {
    it('counts from start to end without the breaks', () => {
        expect(
            workedMinutes([
                at('start', 8, 56),
                at('break_start', 12, 58),
                at('break_end', 14, 6),
                at('end', 18, 58),
            ]),
        ).toBe(8 * 60 + 54);
    });

    it('counts nothing of a break the day ends in, nor of a stretch a new start follows', () => {
        expect(
            workedMinutes([
                at('start', 8),
                at('break_start', 12),
                at('end', 13),
            ]),
        ).toBe(240);
        expect(
            workedMinutes([at('start', 8), at('start', 24), at('end', 25)]),
        ).toBe(60);
        expect(workedMinutes([at('start', 8)])).toBe(0);
    });
});

describe('daySpan', () => {
    it('gives the first start and the last end, none when the day lacks one', () => {
        expect(
            daySpan([at('start', 8), at('break_start', 12), at('end', 17)]),
        ).toEqual({ from: 480, to: 1020 });
        expect(daySpan([at('start', 8)])).toBeNull();
        expect(daySpan([at('end', 17)])).toBeNull();
    });
});
