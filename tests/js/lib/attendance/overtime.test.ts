import { describe, expect, it } from 'vite-plus/test';

import {
    decisionWords,
    overtimeBadge,
    overtimeDay,
    overtimeKey,
    overtimeQuery,
    overtimeTotal,
} from '@/lib/attendance/overtime';
import type { OvertimeDayRow } from '@/types';

const row = (overrides: Partial<OvertimeDayRow> = {}): OvertimeDayRow => ({
    employeeId: 'e-1',
    name: 'Ana López Garza',
    center: 'Planta Apodaca',
    date: '2026-11-30',
    minutes: 120,
    status: 'pending',
    reason: null,
    decidedBy: null,
    overInternalCap: null,
    ...overrides,
});

describe('«Horas extra»', () => {
    it('names a day short, read as a calendar date', () => {
        expect(overtimeDay('2026-11-30')).toBe('Lun 30 nov');
        expect(overtimeDay('2026-12-02')).toBe('Mié 2 dic');
    });

    it('keys a day by its person and date', () => {
        expect(overtimeKey(row())).toBe('e-1|2026-11-30');
    });

    it('adds up the minutes of the chosen days', () => {
        expect(overtimeTotal([row(), row({ minutes: 70 })])).toBe('3 h 10 min');
    });

    it('says each state with its badge', () => {
        expect(overtimeBadge('pending')).toEqual({
            label: 'Por autorizar',
            variant: 'warning',
        });
        expect(overtimeBadge('authorized')).toEqual({
            label: 'Autorizado',
            variant: 'success',
        });
        expect(overtimeBadge('not_authorized')).toEqual({
            label: 'No autorizado',
            variant: 'destructive',
        });
    });

    it('asks the reason of one day as the board says', () => {
        expect(decisionWords('not_authorized', [row()])).toEqual({
            title: 'No autorizar el extra',
            description:
                'Ana López Garza · lunes 30 nov · 2 h. Las horas quedan registradas y el reporte las marca como no autorizadas. La persona lee tu motivo.',
            submit: 'No autorizar extra',
        });
        expect(decisionWords('authorized', [row()]).title).toBe(
            'Autorizar el extra',
        );
        expect(decisionWords('authorized', [row()]).submit).toBe(
            'Autorizar extra',
        );
        expect(decisionWords('authorized', [row()]).description).toContain(
            'las marca como autorizadas',
        );
    });

    it('asks the reason of several days at once', () => {
        expect(
            decisionWords('authorized', [row(), row({ minutes: 70 })]),
        ).toEqual({
            title: 'Autorizar 2 días de extra',
            description:
                '2 días elegidos · 3 h 10 min. Las horas quedan registradas y el reporte las marca como autorizadas. Cada persona lee tu motivo.',
            submit: 'Autorizar extra',
        });
    });

    it('keeps in the address only what differs from Pendientes without a search', () => {
        expect(overtimeQuery({ q: ' ', tab: 'pending' })).toEqual({});
        expect(overtimeQuery({ q: ' Ana ', tab: 'decided' })).toEqual({
            search: 'Ana',
            tab: 'decided',
        });
    });
});
