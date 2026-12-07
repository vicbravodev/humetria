import { describe, expect, it } from 'vitest';
import { dayMarks } from '@/lib/attendance/punch';

describe('dayMarks', () => {
    it('reads the marks the page gives the person of the session, a mark at their own center without a zone', () => {
        expect(
            dayMarks([
                {
                    type: 'start',
                    time: '09:00',
                    date: '2026-11-09',
                    clock: null,
                },
                { type: 'end', time: '17:00', clock: 'America/Tijuana' },
                'nonsense',
            ]),
        ).toEqual([
            { type: 'start', time: '09:00', date: '2026-11-09' },
            { type: 'end', time: '17:00', clock: 'America/Tijuana' },
        ]);
    });

    it('is none for anyone else', () => {
        expect(dayMarks(undefined)).toBeNull();
    });
});
