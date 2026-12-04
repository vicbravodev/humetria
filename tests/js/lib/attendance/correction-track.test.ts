import { describe, expect, it } from 'vite-plus/test';

import { approveAll, judge } from '@/lib/attendance/correction-day';
import { correctionTrack } from '@/lib/attendance/correction-track';
import { item, wednesday } from './correction-fixture';

const track = (detail = wednesday(), approvals = approveAll(detail)) =>
    correctionTrack(detail, judge(detail, approvals));

describe('correctionTrack', () => {
    it('shows the day before as it is and after with what is approved: corrected in place, added dashed', () => {
        const detail = wednesday('18:58', {
            items: [
                item('s', 'start', '08:40 08:00'),
                item('e', 'end', '17:00'),
            ],
            record: [
                {
                    id: 'mark-start',
                    type: 'start',
                    time: '08:40',
                    nextDay: false,
                },
            ],
        });
        const { before, after } = track(detail);

        expect(before.marks.map((mark) => mark.at)).toEqual([520]);
        expect(after?.marks.map((mark) => [mark.at, mark.kind])).toEqual([
            [480, 'correction'],
            [1020, 'asked'],
        ]);
        expect(after?.marks[1]?.label).toBe('Salida');
    });

    it('puts both on one window, and a mark of the next day past 24 h', () => {
        const detail = wednesday('18:58', {
            items: [
                {
                    ...item('e', 'end', '02:00'),

                    requestedAt: '2026-12-03 02:00',
                },
            ],
            record: [{ id: 'a', type: 'start', time: '22:00', nextDay: false }],
        });
        const { window, after } = track(detail);

        expect(after?.marks[1]?.at).toBe(26 * 60);
        expect(window.to).toBeGreaterThanOrEqual(27 * 60);
    });

    it('draws nothing after when what is chosen leaves the day out of order', () => {
        expect(track(wednesday('06:58')).after).toBeNull();
    });
});
