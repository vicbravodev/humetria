import { describe, expect, it } from 'vitest';
import { dayStatus } from '@/lib/attendance/punch-view';

describe('dayStatus', () => {
    it('tells where the day stands from the marks of the person, when the server gave them (board 1)', () => {
        expect(
            dayStatus(
                ['break_start', 'end'],
                [{ type: 'start', time: '08:02' }],
            ),
        ).toEqual({
            kind: 'working',
            title: 'Está trabajando',
            text: 'Entró a las 08:02',
        });
        expect(
            dayStatus(
                ['break_end', 'end'],
                [
                    { type: 'start', time: '08:02' },
                    { type: 'break_start', time: '13:00' },
                ],
            ),
        ).toEqual({
            kind: 'break',
            title: 'En la comida',
            text: 'Desde las 13:00',
        });
        expect(
            dayStatus(
                ['break_start', 'end'],
                [
                    { type: 'start', time: '08:02' },
                    { type: 'break_start', time: '13:00' },
                    { type: 'break_end', time: '13:30' },
                ],
            ),
        ).toEqual({
            kind: 'working',
            title: 'Está trabajando',
            text: 'Regresó a las 13:30',
        });
        expect(
            dayStatus(
                ['start'],
                [
                    { type: 'start', time: '08:02' },
                    { type: 'end', time: '17:01' },
                ],
            ),
        ).toEqual({
            kind: 'done',
            title: 'Jornada terminada',
            text: '08:02 a 17:01',
        });
    });

    it('tells a day ended from its first start to its last end, a return included', () => {
        expect(
            dayStatus(
                ['start'],
                [
                    { type: 'start', time: '08:02' },
                    { type: 'end', time: '17:01' },
                    { type: 'start', time: '19:00' },
                    { type: 'end', time: '20:15' },
                ],
            ).text,
        ).toBe('08:02 a 20:15');
    });
});

describe('dayStatus without marks', () => {
    it('tells only the state when the marks are not known, with no line under it (board 2: never the marks of whoever marked before)', () => {
        expect(dayStatus(['start'], null)).toEqual({
            kind: 'ready',
            title: 'Listo para su entrada',
            text: null,
        });
        expect(dayStatus(['break_end', 'end'], null)).toEqual({
            kind: 'break',
            title: 'En la comida',
            text: null,
        });
        expect(dayStatus(['break_start', 'end'], null)).toEqual({
            kind: 'working',
            title: 'Está trabajando',
            text: null,
        });
    });

    it('tells a day ended, within the window of a return, from one to begin, without its marks (a phone that only knows the name)', () => {
        expect(dayStatus(['start'], null, { returning: true })).toEqual({
            kind: 'done',
            title: 'Jornada terminada',
            text: null,
        });
        expect(dayStatus(['start'], null, { returning: false }).title).toBe(
            'Listo para su entrada',
        );
    });

    it('tells the person of the session the schedule of today before the start (board 1)', () => {
        expect(
            dayStatus(['start'], [], {
                schedule: { minutes: 480, startsAt: '09:00' },
            }),
        ).toEqual({
            kind: 'ready',
            title: 'Listo para su entrada',
            text: 'Su jornada: 8 h desde las 09:00',
        });
        expect(
            dayStatus(['start'], [], {
                schedule: { minutes: 450, startsAt: null },
            }).text,
        ).toBe('Su jornada: 7 h 30 min');
        expect(dayStatus(['start'], []).text).toBeNull();
    });

    it('does not say a thing of an empty day', () => {
        expect(dayStatus(['start'], []).title).toBe('Listo para su entrada');
    });
});
