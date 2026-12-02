import { describe, expect, it } from 'vite-plus/test';

import { correctionTrack } from '@/lib/attendance/correction-track';

describe('correctionTrack', () => {
    const day = {
        date: '2026-11-08',
        marks: [{ type: 'start', time: '08:00', nextDay: false }],
        asked: { type: 'end', time: '17:00', nextDay: false },
    };

    it('shows the day before as it is and after with the requested mark', () => {
        const { before, after } = correctionTrack(day);

        expect(before.marks.map((mark) => mark.at)).toEqual([480]);
        expect(after.marks.map((mark) => [mark.at, mark.kind])).toEqual([
            [480, 'online'],
            [1020, 'asked'],
        ]);
        expect(after.marks[1]?.label).toBe('Salida');
    });

    it('puts both on one window, and a mark of the next day past 24 h', () => {
        const { window, after } = correctionTrack({
            ...day,
            asked: { type: 'end', time: '02:00', nextDay: true },
        });

        expect(after.marks[1]?.at).toBe(26 * 60);
        expect(window.to).toBeGreaterThanOrEqual(27 * 60);
    });

    it('moves a changed mark: the day after has the new hour, corrected, in place of the original, never both', () => {
        const { before, after } = correctionTrack(
            {
                date: '2026-11-08',
                marks: [
                    { type: 'start', time: '08:40', nextDay: false },
                    { type: 'end', time: '17:00', nextDay: false },
                ],
                asked: { type: 'start', time: '08:00', nextDay: false },
            },
            '2026-11-08 08:40',
        );

        expect(before.marks.map((mark) => mark.at)).toEqual([520, 1020]);
        expect(after.marks.map((mark) => [mark.at, mark.kind])).toEqual([
            [1020, 'online'],
            [480, 'correction'],
        ]);
    });
});
