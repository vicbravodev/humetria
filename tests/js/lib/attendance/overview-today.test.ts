import { describe, expect, it } from 'vitest';
import { todayKpis, visitingNote } from '@/lib/attendance/overview-today';
import type { OverviewToday } from '@/types';

const today: OverviewToday = {
    expected: 168,
    arrived: 151,
    notArrived: 9,
    late: 3,
    withoutStart: 12,
    openYesterday: 2,
    tolerance: 10,
};

describe('todayKpis', () => {
    it('reads who has not arrived out of who is waited for, and says who has no start time is not counted', () => {
        const { notArrived } = todayKpis(today);

        expect(notArrived.value).toBe(9);
        expect(notArrived.note).toBe(
            'de 168 con hora de entrada hoy · 151 ya llegaron · 12 sin hora de entrada, que no se cuentan aquí',
        );
        expect([notArrived.arrived, notArrived.expected]).toEqual([151, 168]);
    });

    it('speaks of one who arrived in the singular', () => {
        expect(
            todayKpis({ ...today, expected: 4, arrived: 1, withoutStart: 0 })
                .notArrived.note,
        ).toBe('de 4 con hora de entrada hoy · 1 ya llegó');
    });

    it('says when nobody has a start time today, and leaves out who lacks one when nobody does', () => {
        expect(
            todayKpis({ ...today, expected: 0, arrived: 0, notArrived: 0 })
                .notArrived.note,
        ).toBe(
            'Nadie tiene hora de entrada hoy · 12 sin hora de entrada, que no se cuentan aquí',
        );
        expect(todayKpis({ ...today, withoutStart: 0 }).notArrived.note).toBe(
            'de 168 con hora de entrada hoy · 151 ya llegaron',
        );
    });

    it('names the tolerance of the lateness, or that there is none', () => {
        expect(todayKpis(today).late).toEqual({
            value: 3,
            note: 'pasaron su hora de entrada más 10 min de tolerancia',
        });
        expect(todayKpis({ ...today, tolerance: 0 }).late.note).toBe(
            'pasaron su hora de entrada; la empresa no da tolerancia',
        );
    });

    it('says the tolerance is of each center when the centers in view differ (criterio 4.1)', () => {
        expect(todayKpis({ ...today, tolerance: null }).late.note).toBe(
            'pasaron su hora de entrada, según la tolerancia de cada centro',
        );
    });

    it("reads yesterday's days with no end, and says so when all of them ended", () => {
        expect(todayKpis(today).open).toEqual({
            value: 2,
            note: 'entraron y no marcaron su salida',
        });
        expect(todayKpis({ ...today, openYesterday: 0 }).open.note).toBe(
            'Todas las jornadas de ayer tienen salida.',
        );
    });
});

describe('visitingNote', () => {
    it('says how many marked today on a visit, and nothing when nobody did (criterio 4.2)', () => {
        expect(visitingNote(0)).toBeNull();
        expect(visitingNote(1)).toBe(
            'Hoy de visita: 1 persona marcó en otro centro habilitado para ella; su semana sigue en su centro.',
        );
        expect(visitingNote(3)).toBe(
            'Hoy de visita: 3 personas marcaron en otro centro habilitado para ellas; su semana sigue en su centro.',
        );
    });
});
