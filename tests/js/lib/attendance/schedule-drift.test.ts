import { describe, expect, it } from 'vitest';
import {
    coverageDays,
    differenceText,
    tomorrowText,
} from '@/lib/attendance/schedule-drift';

describe('differenceText', () => {
    it('signs the average difference of a day, over or under what was agreed', () => {
        expect(differenceText(70)).toBe('+1 h 10 min al día');
        expect(differenceText(-45)).toBe('−45 min al día');
        expect(differenceText(120)).toBe('+2 h al día');
    });
});

describe('coverageDays', () => {
    it('names each weekday with how many people it expects, Monday first', () => {
        expect(
            coverageDays([168, 168, 168, 168, 166, 41, 12]).map((day) => [
                day.short,
                day.count,
                day.tip,
            ]),
        ).toEqual([
            [
                'Lun',
                168,
                'Lunes: 168 personas con horario ese día. Son las que esperas que marquen.',
            ],
            [
                'Mar',
                168,
                'Martes: 168 personas con horario ese día. Son las que esperas que marquen.',
            ],
            [
                'Mié',
                168,
                'Miércoles: 168 personas con horario ese día. Son las que esperas que marquen.',
            ],
            [
                'Jue',
                168,
                'Jueves: 168 personas con horario ese día. Son las que esperas que marquen.',
            ],
            [
                'Vie',
                166,
                'Viernes: 166 personas con horario ese día. Son las que esperas que marquen.',
            ],
            [
                'Sáb',
                41,
                'Sábado: 41 personas con horario ese día. Son las que esperas que marquen.',
            ],
            [
                'Dom',
                12,
                'Domingo: 12 personas con horario ese día. Son las que esperas que marquen.',
            ],
        ]);
        expect(coverageDays([1, 0, 0, 0, 0, 0, 0])[0]?.tip).toBe(
            'Lunes: 1 persona con horario ese día. Es la que esperas que marque.',
        );
        expect(coverageDays([0, 0, 0, 0, 0, 0, 0])[0]?.tip).toBe(
            'Lunes: nadie tiene horario ese día.',
        );
    });
});

describe('tomorrowText', () => {
    it("says whom to expect tomorrow, by the company's calendar", () => {
        // Monday 23 November 2026: tomorrow is Tuesday.
        expect(tomorrowText([168, 160, 0, 0, 0, 0, 12], '2026-11-23')).toBe(
            'Mañana, martes, esperas a 160.',
        );
        // A Sunday: tomorrow is Monday.
        expect(tomorrowText([1, 0, 0, 0, 0, 0, 0], '2026-11-29')).toBe(
            'Mañana, lunes, esperas a 1.',
        );
        expect(tomorrowText([0, 0, 0, 0, 0, 0, 0], '2026-11-29')).toBe(
            'Mañana, lunes, nadie tiene horario.',
        );
    });
});
