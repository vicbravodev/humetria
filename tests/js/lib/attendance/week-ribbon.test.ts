import { describe, expect, it } from 'vitest';
import {
    RIBBON_CAP_MINUTES,
    RIBBON_INITIALS,
    ribbonAway,
    ribbonBars,
    ribbonLabel,
    ribbonTips,
} from '@/lib/attendance/week-ribbon';

const hours = (h: number): number => h * 60;
const none = { worked: 0, overtime: 0 };

describe('ribbonBars', () => {
    it('always draws seven bars, Monday to Sunday, empty where nothing was worked', () => {
        const bars = ribbonBars([{ worked: hours(8), overtime: 0 }]);

        expect(bars).toHaveLength(7);
        expect(bars[0]).toMatchObject({ empty: false });
        expect(bars[6]).toEqual({
            empty: true,
            ordinary: 0,
            overtime: 0,
            over: false,
        });
    });

    it('caps the bar at 12 h, so 6 h fills half of it', () => {
        expect(RIBBON_CAP_MINUTES).toBe(hours(12));
        expect(ribbonBars([{ worked: hours(6), overtime: 0 }])[0]).toEqual({
            empty: false,
            ordinary: 50,
            overtime: 0,
            over: false,
        });
    });

    it('stacks the overtime on the ordinary hours', () => {
        expect(
            ribbonBars([{ worked: hours(9), overtime: hours(3) }])[0],
        ).toEqual({ empty: false, ordinary: 50, overtime: 25, over: false });
    });

    it('marks a day of more than 12 h, and never grows past the cap', () => {
        const bar = ribbonBars([{ worked: hours(13), overtime: hours(5) }])[0];

        expect(bar?.over).toBe(true);
        expect(bar?.ordinary).toBeCloseTo((8 / 12) * 100);
        expect(bar?.overtime).toBeCloseTo((4 / 12) * 100);
    });

    it('does not mark exactly 12 h', () => {
        expect(
            ribbonBars([{ worked: hours(12), overtime: 0 }])[0],
        ).toMatchObject({ ordinary: 100, over: false });
    });

    it('ignores days past the seventh', () => {
        expect(ribbonBars(Array.from({ length: 9 }, () => none))).toHaveLength(
            7,
        );
    });
});

describe('ribbonLabel', () => {
    it('reads each day for a screen reader, naming the days with no hours', () => {
        const days = [
            { worked: hours(8), overtime: 0 },
            { worked: hours(9) + 30, overtime: 90 },
        ];

        expect(ribbonLabel(days)).toBe(
            'Horas por día: lunes 8 h, martes 9 h 30 min, miércoles sin horas, jueves sin horas, viernes sin horas, sábado sin horas, domingo sin horas',
        );
    });
});

describe('days away', () => {
    const days = [
        { worked: 0, overtime: 0, absent: true },
        { worked: hours(4), overtime: 0, absent: true },
        { worked: 0, overtime: 0, absent: false },
        none,
    ];

    it('draws as away only a day of vacations or leave with no hours: a day worked draws its hours', () => {
        expect(ribbonAway(days)).toEqual([
            true,
            false,
            false,
            false,
            false,
            false,
            false,
        ]);
    });

    it('says «ausente», not «sin horas», of a day away, and the hours of one worked', () => {
        expect(ribbonLabel(days)).toBe(
            'Horas por día: lunes ausente, martes 4 h, miércoles sin horas, jueves sin horas, viernes sin horas, sábado sin horas, domingo sin horas',
        );
    });
});

describe('RIBBON_INITIALS', () => {
    it('names the seven bars by the initial of their day, Monday first, to go under them', () => {
        expect(RIBBON_INITIALS).toEqual(['L', 'M', 'M', 'J', 'V', 'S', 'D']);
    });
});

describe('ribbonTips', () => {
    it('says each day with its ordinary and overtime hours', () => {
        const tips = ribbonTips([
            { worked: hours(8) + 23, overtime: 23 },
            { worked: hours(8), overtime: 0 },
        ]);

        expect(tips).toHaveLength(7);
        expect(tips[0]).toBe(
            'Lunes · 8 h 23 min trabajadas (8 h ordinarias + 23 min extra)',
        );
        expect(tips[1]).toBe('Martes · 8 h trabajadas');
        expect(tips[6]).toBe('Domingo · sin horas');
    });

    it('warns past twelve hours and names an approved absence', () => {
        const tips = ribbonTips([
            { worked: hours(13), overtime: hours(5) },
            { worked: 0, overtime: 0, absent: true },
        ]);

        expect(tips[0]).toBe(
            'Lunes · 13 h trabajadas (8 h ordinarias + 5 h extra, más de 12 h)',
        );
        expect(tips[1]).toBe(
            'Martes · ausencia aprobada (vacaciones o permiso)',
        );
    });

    it('speaks of a schedule when the hours are agreed, not worked', () => {
        const tips = ribbonTips(
            [{ worked: hours(8), overtime: 0 }],
            'pactadas',
        );

        expect(tips[0]).toBe('Lunes · 8 h pactadas');
        expect(tips[5]).toBe('Sábado · día de descanso');
        expect(ribbonTips([], 'pactadas')[0]).toBe(
            'Lunes · sin horario pactado',
        );
    });
});
