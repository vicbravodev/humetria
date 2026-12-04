import { describe, expect, it } from 'vite-plus/test';
import {
    dayZone,
    legendItems,
    openWeeks,
    reportTrack,
    reportWeeks,
    shortDay,
    weekCaption,
    weekHours,
} from '@/lib/attendance/report-week';
import type { ReportDay } from '@/types';

const day = (overrides: Partial<ReportDay> = {}): ReportDay => ({
    date: '2026-11-23',
    start: '08:00',
    end: '17:00',
    endDate: '2026-11-23',
    breakMinutes: 0,
    workedMinutes: 540,
    ordinaryMinutes: 480,
    doubleMinutes: 60,
    tripleMinutes: 0,
    restDayMinutes: 0,
    evidence: 'Fuerte',
    corrections: [],
    confirmation: 'sin confirmar',
    flags: [],
    marks: [],
    ...overrides,
});

const mark = (type: string, time: string, date = '2026-11-23') => ({
    id: `${type}-${time}`,
    type,
    date,
    time,
});

describe('reportWeeks', () => {
    it('groups the days by their Monday to Sunday, in order, each week with its answer and its ribbon', () => {
        const weeks = reportWeeks([
            day({ date: '2026-11-23', confirmation: 'confirmado' }),
            day({ date: '2026-11-29', confirmation: 'confirmado' }),
            day({ date: '2026-11-30', workedMinutes: 600 }),
        ]);

        expect(weeks.map((week) => [week.start, week.end])).toEqual([
            ['2026-11-23', '2026-11-29'],
            ['2026-11-30', '2026-12-06'],
        ]);
        expect(weeks.map((week) => week.days.length)).toEqual([2, 1]);
        expect(weeks.map((week) => week.answer)).toEqual([
            'confirmado',
            'sin confirmar',
        ]);
        expect(weeks[1]?.ribbon[0]).toEqual({ worked: 600, overtime: 60 });
        expect(weeks[0]?.ribbon[6]).toEqual({ worked: 540, overtime: 60 });
    });

    it('has no weeks without days', () => {
        expect(reportWeeks([])).toEqual([]);
    });
});

describe('weekCaption', () => {
    it('names the days of the week and its month once', () => {
        expect(weekCaption('2026-11-23', '2026-11-29')).toBe(
            'Semana del 23 al 29 de noviembre',
        );
    });

    it('names both months when the week crosses one', () => {
        expect(weekCaption('2026-11-30', '2026-12-06')).toBe(
            'Semana del 30 de noviembre al 6 de diciembre',
        );
    });
});

describe('weekHours', () => {
    it('adds the week as criterio 2.9 splits it: ordinary, double, triple and rest day worked', () => {
        expect(
            weekHours([
                day({ tripleMinutes: 30 }),
                day({ doubleMinutes: 60, restDayMinutes: 240 }),
            ]),
        ).toBe('16 h · 2 h doble · 30 min triple · 4 h en descanso');
    });
});

describe('openWeeks', () => {
    it('opens the first week and every week with a warning', () => {
        const weeks = reportWeeks([
            day({ date: '2026-11-23' }),
            day({ date: '2026-11-30' }),
            day({ date: '2026-12-07', flags: ['Sin marca de fin'] }),
            day({ date: '2026-12-14', flags: ['Marcó en campo'] }),
        ]);

        expect(openWeeks(weeks)).toEqual(['2026-11-23', '2026-12-07']);
    });
});

describe('shortDay', () => {
    it('names the weekday in three letters and the day of the month', () => {
        expect(shortDay('2026-11-23')).toBe('Lun 23');
        expect(shortDay('2026-11-25')).toBe('Mié 25');
        expect(shortDay('2026-12-06')).toBe('Dom 6');
    });
});

describe('dayZone', () => {
    it('keeps the offset of the zone the day was read in', () => {
        expect(dayZone('UTC−06:00 · America/Mexico_City')).toBe('UTC−06:00');
    });

    it('is nothing without a zone', () => {
        expect(dayZone(undefined)).toBeNull();
        expect(dayZone('')).toBeNull();
    });
});

describe('reportTrack', () => {
    it('places each mark in minutes of the day, the next day past 1440, named by its type', () => {
        const track = reportTrack(
            day({
                marks: [
                    mark('start', '22:00'),
                    mark('end', '06:30', '2026-11-24'),
                ],
                doubleMinutes: 30,
                tripleMinutes: 15,
                workedMinutes: 510,
            }),
        );

        expect(track.marks).toEqual([
            { at: 1320, kind: 'online', label: 'Entrada', type: 'start' },
            { at: 1830, kind: 'online', label: 'Salida', type: 'end' },
        ]);
        expect(track.overtimeMinutes).toBe(45);
        expect(track.overTwelve).toBe(false);
        expect(track.open).toBeNull();
        expect(track.scheduledStart).toBeNull();
    });

    it('names the center of a mark taken on a visit', () => {
        const track = reportTrack(
            day({
                marks: [
                    { ...mark('start', '08:00'), visit: 'Oficinas Tijuana' },
                    mark('end', '16:00'),
                ],
            }),
        );

        expect(track.marks.map((each) => each.label)).toEqual([
            'Entrada de visita en Oficinas Tijuana',
            'Salida',
        ]);
    });

    it('is serious past twelve hours and running only while the day is «En curso»', () => {
        expect(reportTrack(day({ workedMinutes: 721 })).overTwelve).toBe(true);
        expect(reportTrack(day({ flags: ['En curso'] })).open).toBe('running');
        expect(reportTrack(day({ flags: ['Sin marca de fin'] })).open).toBe(
            null,
        );
    });

    it('draws each mark as it was taken: online, without a connection (hollow) or corrected by RH (a diamond)', () => {
        const track = reportTrack(
            day({
                marks: [
                    { ...mark('start', '08:00'), kind: 'offline' },
                    { ...mark('end', '17:00'), kind: 'correction' },
                ],
            }),
        );

        expect(track.marks.map((point) => point.kind)).toEqual([
            'offline',
            'correction',
        ]);
    });

    it('takes no marks for a day without them', () => {
        const { marks, ...rest } = day();

        expect(marks).toEqual([]);
        expect(reportTrack(rest).marks).toEqual([]);
    });
});

describe('legendItems', () => {
    it('explains only what the rows show', () => {
        const worked = reportTrack(
            day({
                doubleMinutes: 0,
                marks: [mark('start', '08:00'), mark('end', '16:00')],
            }),
        );
        const everything = reportTrack(
            day({
                marks: [
                    mark('start', '08:00'),
                    mark('break_start', '12:00'),
                    mark('break_end', '13:00'),
                    mark('end', '18:00'),
                ],
            }),
        );
        const open = reportTrack(day({ marks: [mark('start', '09:00')] }));

        expect(legendItems([worked])).toEqual(['worked', 'mark']);
        expect(legendItems([everything, open])).toEqual([
            'worked',
            'overtime',
            'pause',
            'open',
            'mark',
        ]);
        expect(legendItems([])).toEqual([]);
    });

    it('explains the hollow point and the diamond only when a row draws them', () => {
        const offline = reportTrack(
            day({
                doubleMinutes: 0,
                marks: [
                    { ...mark('start', '08:00'), kind: 'offline' },
                    mark('end', '16:00'),
                ],
            }),
        );
        const corrected = reportTrack(
            day({
                doubleMinutes: 0,
                marks: [
                    mark('start', '08:00'),
                    { ...mark('end', '16:00'), kind: 'correction' },
                ],
            }),
        );
        const onlyOffline = reportTrack(
            day({
                doubleMinutes: 0,
                marks: [
                    { ...mark('start', '08:00'), kind: 'offline' },
                    { ...mark('end', '16:00'), kind: 'offline' },
                ],
            }),
        );

        expect(legendItems([offline])).toEqual(['worked', 'mark', 'offline']);
        expect(legendItems([corrected, offline])).toEqual([
            'worked',
            'mark',
            'offline',
            'correction',
        ]);
        expect(legendItems([onlyOffline])).toEqual(['worked', 'offline']);
    });
});
