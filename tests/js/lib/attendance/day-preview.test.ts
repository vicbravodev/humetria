import { describe, expect, it } from 'vitest';
import { addedRow, sheetRows } from '@/lib/attendance/day-correction';
import { previewText } from '@/lib/attendance/day-verdict';
import {
    nextDayLabel,
    openingRows,
    refusedAsk,
    weekAsk,
} from '@/lib/attendance/day-ask';
import { mark, wednesday, pending, edited } from './day-fixture';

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
