import { describe, expect, it } from 'vitest';
import {
    addedRow,
    dayChanges,
    judgeDay,
    previewText,
    sendBlocked,
    sheetRows,
    showsNextDay,
} from '@/lib/attendance/day-correction';
import {
    nextDayLabel,
    openingRows,
    refusedAsk,
    weekAsk,
} from '@/lib/attendance/day-ask';
import type { SheetRow } from '@/lib/attendance/day-correction';
import type { WeekRequest } from '@/lib/attendance/correction';

const mark = (id: string, type: string, time: string, nextDay = false) => ({
    id,
    type,
    time,
    nextDay,
});

const wednesday = {
    date: '2026-12-02',
    marks: [
        mark('a', 'start', '00:36'),
        mark('b', 'break_start', '00:37'),
        mark('c', 'break_end', '00:39'),
        mark('d', 'end', '00:43'),
    ],
};

const pending = (over: Partial<WeekRequest>): WeekRequest => ({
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

const edited = (rows: SheetRow[], times: string[]): SheetRow[] =>
    rows.map((row, place) => ({ ...row, time: times[place] ?? row.time }));

describe('sheetRows', () => {
    it('opens a row per mark of the day at its registered time', () => {
        expect(sheetRows(wednesday, [])[0]).toEqual({
            key: 'a',
            markId: 'a',
            type: 'start',
            registered: '00:36',
            asked: null,
            time: '00:36',
            nextDay: false,
        });
    });

    it('locks what already waits for RH, a mark added too, and ignores what is resolved or of another day', () => {
        const rows = sheetRows(wednesday, [
            pending({}),
            pending({
                id: 'r2',
                markId: null,
                type: 'end',
                time: '06:00',
                date: '2026-12-03',
                previous: null,
            }),
            pending({ id: 'r3', markId: 'd', status: 'rejected' }),
            pending({ id: 'r4', markId: null, day: '2026-12-01' }),
        ]);

        expect(rows.map((row) => [row.key, row.asked, row.nextDay])).toEqual([
            ['a', '08:56', false],
            ['b', null, false],
            ['c', null, false],
            ['d', null, false],
            ['r2', '06:00', true],
        ]);
    });
});

describe('addedRow', () => {
    it('suggests the mark that follows the last one of the day', () => {
        const day = (types: string[]) =>
            sheetRows(
                {
                    date: '2026-12-02',
                    marks: types.map((type, place) =>
                        mark(String(place), type, '09:00'),
                    ),
                },
                [],
            );

        expect(addedRow(day([]), 'n').type).toBe('start');
        expect(addedRow(day(['start']), 'n').type).toBe('end');
        expect(addedRow(day(['start', 'break_start']), 'n').type).toBe(
            'break_end',
        );
        expect(addedRow(day(['start', 'end']), 'n').type).toBe('start');
        expect(addedRow([], 'n', '07:58')).toMatchObject({
            markId: null,
            registered: null,
            time: '07:58',
        });
    });
});

describe('dayChanges', () => {
    it('asks only for what changed and for what is added with a time', () => {
        const rows = [
            ...edited(sheetRows(wednesday, [pending({})]), [
                '00:36',
                '12:58',
                '00:39',
                '00:43',
            ]),
            addedRow([], 'n'),
            addedRow([], 'm', '19:00'),
        ];
        const moved = rows.map((row) =>
            row.key === 'd' ? { ...row, nextDay: true } : row,
        );

        expect(dayChanges(moved)).toEqual([
            { markId: 'b', type: 'break_start', time: '12:58', nextDay: false },
            { markId: 'd', type: 'end', time: '00:43', nextDay: true },
            { markId: null, type: 'start', time: '19:00', nextDay: false },
        ]);
    });
});

describe('a mark of the next day', () => {
    const night = {
        date: '2026-12-02',
        marks: [mark('a', 'start', '22:00'), mark('b', 'end', '06:00', true)],
    };

    it('is not a change while it is left as recorded, and is one when moved to the same day', () => {
        const rows = sheetRows(night, []);

        expect(dayChanges(rows)).toEqual([]);
        expect(
            dayChanges(rows.map((row) => ({ ...row, nextDay: false }))),
        ).toEqual([
            { markId: 'b', type: 'end', time: '06:00', nextDay: false },
        ]);
    });
});

describe('judgeDay', () => {
    const rows = edited(sheetRows(wednesday, []), [
        '08:56',
        '12:58',
        '14:06',
        '06:58',
    ]);

    it('says which hour falls before the one it should follow, and how to write the evening', () => {
        expect(judgeDay(rows)).toBe(
            'Su salida (06:58) queda antes de su regreso de comer (14:06). Las 6:58 de la tarde son las 18:58. Si salió después de medianoche, márquelo en esa hora como «al día siguiente».',
        );
    });

    it('does not offer an evening that would not help either', () => {
        expect(
            judgeDay(edited(rows, ['08:56', '12:58', '11:00', '18:00'])),
        ).toBe(
            'Su regreso de comer (11:00) queda antes de su salida a comer (12:58). Si fue después de medianoche, márquelo en esa hora como «al día siguiente».',
        );
    });

    it('takes a day in order, also with an end after midnight', () => {
        expect(
            judgeDay(edited(rows, ['08:56', '12:58', '14:06', '18:58'])),
        ).toBeNull();
        expect(
            judgeDay(
                rows.map((row) =>
                    row.key === 'd' ? { ...row, nextDay: true } : row,
                ),
            ),
        ).toBeNull();
    });

    it('counts what already waits for RH', () => {
        const waiting = sheetRows(wednesday, [
            pending({ id: 'r', markId: 'd', type: 'end', time: '06:58' }),
        ]);

        expect(
            judgeDay(edited(waiting, ['08:56', '12:58', '14:06'])),
        ).toContain('Su salida (06:58) queda antes');
    });

    it('says nothing when nothing is asked yet', () => {
        expect(
            judgeDay(
                sheetRows(
                    { date: '2026-12-02', marks: [mark('a', 'end', '18:00')] },
                    [],
                ),
            ),
        ).toBeNull();
    });

    it('names the pair when the hours are in order but the marks are not', () => {
        const day = sheetRows(
            { date: '2026-12-02', marks: [mark('a', 'start', '09:00')] },
            [],
        );

        expect(
            judgeDay([
                ...day,
                { ...addedRow([], 'n', '10:00'), type: 'start' },
            ]),
        ).toBe(
            'Con esas horas, la entrada (10:00) no puede ir después de la entrada (09:00).',
        );
        expect(judgeDay([{ ...addedRow([], 'n', '18:00'), type: 'end' }])).toBe(
            'Su día quedaría sin una entrada antes de la salida (18:00).',
        );
    });
});

describe('previewText', () => {
    it('says how the day would read and what it would count', () => {
        const rows = edited(sheetRows(wednesday, []), [
            '08:56',
            '12:58',
            '14:06',
            '18:58',
        ]);

        expect(previewText(rows)).toBe(
            '08:56 a 18:58 con comida de 12:58 a 14:06: 8 h 54 min. Si Recursos Humanos la aprueba, vuelve a revisar su semana.',
        );
    });

    it('says that only the mark added is asked', () => {
        const day = sheetRows(
            { date: '2026-12-03', marks: [mark('a', 'start', '08:58')] },
            [],
        );

        expect(previewText([...day, addedRow(day, 'n', '18:05')])).toBe(
            '08:58 a 18:05: 9 h 7 min. Solo se pide la salida; la entrada no cambia.',
        );
    });

    it('says a day that stays without its end', () => {
        expect(previewText([addedRow([], 'n', '09:00')])).toBe(
            'Su día queda sin salida. Si Recursos Humanos la aprueba, vuelve a revisar su semana.',
        );
    });

    it('says nothing with no change or with hours that do not fit', () => {
        expect(previewText(sheetRows(wednesday, []))).toBeNull();
        expect(
            previewText(
                edited(sheetRows(wednesday, []), [
                    '08:56',
                    '12:58',
                    '14:06',
                    '06:58',
                ]),
            ),
        ).toBeNull();
    });
});

describe('showsNextDay', () => {
    it('offers «al día siguiente» to an hour earlier than the one before, and keeps it once said', () => {
        const rows = edited(sheetRows(wednesday, []), [
            '08:56',
            '12:58',
            '14:06',
            '06:58',
        ]);

        expect(rows.map((_, place) => showsNextDay(rows, place))).toEqual([
            false,
            false,
            false,
            true,
        ]);
        expect(
            showsNextDay([{ ...addedRow([], 'n', '09:00'), nextDay: true }], 0),
        ).toBe(true);
    });
});

describe('sendBlocked', () => {
    const rows = edited(sheetRows(wednesday, []), [
        '08:56',
        '12:58',
        '14:06',
        '18:58',
    ]);

    it('sends a change that fits, and nothing else', () => {
        expect(sendBlocked(rows, true)).toBe(false);
        expect(sendBlocked(sheetRows(wednesday, []), true)).toBe(true);
        expect(sendBlocked([...rows, addedRow(rows, 'n')], true)).toBe(true);
        expect(sendBlocked(edited(rows, ['19:00']), true)).toBe(true);
    });

    it('leaves the server to judge when the day was not read', () => {
        expect(
            sendBlocked(
                [{ ...addedRow([], 'n', '18:00'), type: 'end' }],
                false,
            ),
        ).toBe(false);
    });
});

describe('opening the sheet', () => {
    const week = {
        days: [wednesday, { date: '2026-12-03', marks: [] }],
        requests: [pending({})],
    };

    it('opens a day of the week with its marks and what waits', () => {
        expect(openingRows(weekAsk(week, '2026-12-02'))).toHaveLength(4);
    });

    it('opens a day with no marks on a first one to add', () => {
        expect(openingRows(weekAsk(week, '2026-12-03'))).toEqual([
            addedRow([], 'new-0'),
        ]);
    });

    it('opens a mark refused on its hour, with a day it has not read', () => {
        const ask = refusedAsk({ date: '2026-12-04', time: '07:58' });

        expect(ask.read).toBe(false);
        expect(openingRows(ask)).toEqual([addedRow([], 'new-0', '07:58')]);
    });
});

describe('nextDayLabel', () => {
    it('names the mark that fell after midnight', () => {
        expect(nextDayLabel('end')).toBe(
            'La salida fue después de medianoche, al día siguiente',
        );
        expect(nextDayLabel('break_end')).toBe(
            'El regreso de comer fue después de medianoche, al día siguiente',
        );
    });
});
