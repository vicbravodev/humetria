import { describe, expect, it } from 'vitest';
import { addedRow, sheetRows } from '@/lib/attendance/day-correction';
import { dayMisfit, judgeDay, misfitHelp } from '@/lib/attendance/day-verdict';
import { edited, pending, wednesday } from './day-fixture';

describe('dayMisfit', () => {
    it('points at the field of the hour that does not fit, with why', () => {
        const rows = edited(sheetRows(wednesday, []), [
            '08:56',
            '12:58',
            '14:06',
            '06:58',
        ]);

        expect(dayMisfit(rows)).toEqual({ key: 'd', why: judgeDay(rows) });
    });

    it('points at the hour the person changed when it is the one before that no longer fits', () => {
        const rows = edited(sheetRows(wednesday, []), ['00:38']);

        expect(dayMisfit(rows)?.key).toBe('a');
    });

    it('points at nothing when the day is in order or nothing is asked', () => {
        expect(dayMisfit(sheetRows(wednesday, []))).toBeNull();
    });
});

describe('misfitHelp', () => {
    it('asks to correct the marked hour or add the one that is missing', () => {
        const rows = edited(sheetRows(wednesday, []), [
            '08:56',
            '12:58',
            '14:06',
            '06:58',
        ]);

        expect(misfitHelp(rows)).toBe(
            'Corrija la hora marcada o agregue la marca que falta para poder enviar.',
        );
    });

    it('sends to Recursos Humanos when the hour that does not fit already waits for them', () => {
        const rows = [
            ...sheetRows(wednesday, [
                pending({ id: 'r1', markId: 'd', type: 'end', time: '00:10' }),
            ]),
            { ...addedRow(sheetRows(wednesday, []), 'new'), time: '23:00' },
        ];

        expect(dayMisfit(rows)?.key).toBe('d');
        expect(misfitHelp(rows)).toBe(
            'Esa hora ya está pedida: para poder enviar, pida a Recursos Humanos que la rechace.',
        );
    });

    it('says nothing of a day in order', () => {
        expect(misfitHelp(sheetRows(wednesday, []))).toBeNull();
    });
});
