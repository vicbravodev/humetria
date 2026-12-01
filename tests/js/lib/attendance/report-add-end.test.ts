import { describe, expect, it } from 'vitest';
import {
    addedEndAt,
    openStart,
    zoneCity,
} from '@/lib/attendance/report-add-end';
import type { ReportDay, ReportMark } from '@/types';

function day(
    flags: string[],
    marks?: ReportMark[],
): Pick<ReportDay, 'flags' | 'marks'> {
    return marks === undefined ? { flags } : { flags, marks };
}

describe('openStart', () => {
    it('gives the start of a day without its end, the last one when there are two', () => {
        expect(
            openStart(
                day(
                    ['Sin marca de fin'],
                    [
                        {
                            id: 'a',
                            type: 'start',
                            date: '2026-11-05',
                            time: '08:00',
                        },
                        {
                            id: 'b',
                            type: 'end',
                            date: '2026-11-05',
                            time: '12:00',
                        },
                        {
                            id: 'c',
                            type: 'start',
                            date: '2026-11-05',
                            time: '13:00',
                        },
                    ],
                ),
            ),
        ).toEqual({
            id: 'c',
            type: 'start',
            date: '2026-11-05',
            time: '13:00',
        });
    });

    it('gives nothing for a day with its end, one still going, or one with no start left', () => {
        const start = {
            id: 'a',
            type: 'start',
            date: '2026-11-05',
            time: '08:00',
        };

        expect(openStart(day([], [start]))).toBeNull();
        expect(openStart(day(['En curso'], [start]))).toBeNull();
        expect(openStart(day(['Sin marca de fin'], []))).toBeNull();
        expect(openStart(day(['Sin marca de fin']))).toBeNull();
    });
});

describe('addedEndAt', () => {
    it('writes the local time the server reads, the same day or the next one', () => {
        expect(addedEndAt('2026-11-05', false, '17:00')).toBe(
            '2026-11-05 17:00',
        );
        expect(addedEndAt('2026-11-05', true, '06:00')).toBe(
            '2026-11-06 06:00',
        );
        expect(addedEndAt('2026-12-31', true, '06:00')).toBe(
            '2027-01-01 06:00',
        );
        expect(addedEndAt('2028-02-28', true, '06:00')).toBe(
            '2028-02-29 06:00',
        );
    });
});

describe('zoneCity', () => {
    it('names the city of the zone the day was read in', () => {
        expect(zoneCity('UTC−06:00 · America/Mexico_City')).toBe(
            'Ciudad de México',
        );
        expect(zoneCity('UTC−08:00 · America/Tijuana')).toBe('Tijuana');
        expect(zoneCity('UTC−05:00 · America/New_York')).toBe('New York');
        expect(zoneCity('')).toBeNull();
    });
});
