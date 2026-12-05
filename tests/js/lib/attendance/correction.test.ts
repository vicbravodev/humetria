import { describe, expect, it } from 'vitest';
import type { DayDraft } from '@/lib/attendance/correction';
import {
    clockNow,
    correctionBody,
    correctionReason,
    dayAfter,
    weekRequests,
} from '@/lib/attendance/correction';

describe('dayAfter', () => {
    it('crosses months and years on the calendar', () => {
        expect(dayAfter('2026-11-08')).toBe('2026-11-09');
        expect(dayAfter('2026-11-30')).toBe('2026-12-01');
        expect(dayAfter('2026-12-31')).toBe('2027-01-01');
    });
});

describe('correctionBody', () => {
    const draft: DayDraft = {
        date: '2026-11-08',
        changes: [
            { markId: 'm1', type: 'start', time: '22:00', nextDay: false },
            { markId: null, type: 'end', time: '06:00', nextDay: true },
        ],
        reason: '  Turno de noche, el QR no cargaba.  ',
    };

    it('sends every change of the day with its local time, the reason trimmed and the week read', () => {
        expect(correctionBody(draft, '2026-11-02')).toEqual({
            changes: [
                {
                    mark_id: 'm1',
                    mark_type: 'start',
                    proposed_at: '2026-11-08 22:00',
                },
                {
                    mark_id: null,
                    mark_type: 'end',
                    proposed_at: '2026-11-09 06:00',
                },
            ],
            reason: 'Turno de noche, el QR no cargaba.',
            start: '2026-11-02',
        });
    });

    it('sends no week when there is none', () => {
        expect(correctionBody(draft, null)).not.toHaveProperty('start');
    });
});

describe('correctionReason', () => {
    it('names a validation error of the form apart from the week', () => {
        expect(correctionReason('invalid')).toBe('invalid_request');
        expect(correctionReason('too_old')).toBe('too_old');
    });
});

describe('clockNow', () => {
    it("reads the day and the time in the company's time zone, whatever the phone's", () => {
        // 05:50 UTC on 10 November is 23:50 of the 9th in Mexico City.
        expect(
            clockNow(
                new Date(Date.UTC(2026, 10, 10, 5, 50)),
                'America/Mexico_City',
            ),
        ).toEqual({ date: '2026-11-09', time: '23:50' });
        expect(clockNow(new Date(Date.UTC(2026, 10, 10, 0, 5)), 'UTC')).toEqual(
            { date: '2026-11-10', time: '00:05' },
        );
    });
});

describe('weekRequests', () => {
    it('reads the requests it can, and none when there is no list', () => {
        const request = {
            id: 'r1',
            markId: null,
            type: 'end',
            day: '2026-11-03',
            date: '2026-11-03',
            time: '18:00',
            previous: null,
            status: 'pending',
            superseded: false,
            note: null,
        };

        expect(
            weekRequests([request, 3, null, [], { ...request, status: 1 }]),
        ).toEqual([request]);
        expect(weekRequests(undefined)).toEqual([]);
    });
});
