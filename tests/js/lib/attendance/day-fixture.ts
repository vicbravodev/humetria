import type { WeekRequest } from '@/lib/attendance/correction';
import type { SheetRow } from '@/lib/attendance/day-correction';

export const mark = (id: string, type: string, time: string) => ({
    id,
    type,
    time,
    nextDay: false,
});

export const wednesday = {
    date: '2026-12-02',
    marks: [
        mark('a', 'start', '00:36'),
        mark('b', 'break_start', '00:37'),
        mark('c', 'break_end', '00:39'),
        mark('d', 'end', '00:43'),
    ],
};

export const pending = (over: Partial<WeekRequest>): WeekRequest => ({
    id: 'r1',
    markId: 'a',
    type: 'start',
    day: '2026-12-02',
    date: '2026-12-02',
    time: '08:56',
    previous: '00:36',
    superseded: false,
    status: 'pending',
    note: null,
    ...over,
});

export const edited = (rows: SheetRow[], times: string[]): SheetRow[] =>
    rows.map((row, place) => ({ ...row, time: times[place] ?? row.time }));
