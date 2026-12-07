import { describe, expect, it } from 'vitest';
import {
    pendingSaid,
    requestDays,
    sheetTitle,
} from '@/lib/attendance/request-days';
import type { WeekRequest } from '@/lib/attendance/correction';

const request = (over: Partial<WeekRequest>): WeekRequest => ({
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

describe('requestDays', () => {
    it('groups what was asked by day, the latest day first, each in order of time', () => {
        const days = requestDays([
            request({ id: '2', type: 'end', time: '18:58' }),
            request({ id: '1' }),
            request({ id: '3', day: '2026-11-24', date: '2026-11-24' }),
        ]);

        expect(days.map((day) => [day.day, day.title, day.status])).toEqual([
            ['2026-12-02', 'Miércoles 2 · 2 marcas', 'pending'],
            ['2026-11-24', 'Martes 24 · 1 marca', 'pending'],
        ]);
        expect(days[0]?.waiting.map((one) => one.id)).toEqual(['1', '2']);
        expect(days[0]?.lines).toEqual([]);
    });

    it('keeps the order of the record when a time asked does not fit', () => {
        const [day] = requestDays([
            request({ id: '2', type: 'end', time: '06:58', previous: '00:43' }),
            request({ id: '1', time: '08:56', previous: '00:36' }),
        ]);

        expect(day?.waiting.map((one) => one.id)).toEqual(['1', '2']);
    });

    it('says what was approved and what was not, with what RH wrote', () => {
        const [day] = requestDays([
            request({
                id: '1',
                status: 'approved',
                type: 'end',
                time: '16:30',
            }),
            request({
                id: '2',
                status: 'rejected',
                time: '07:00',
                note: 'La pantalla registró su llegada a las 07:55',
            }),
        ]);

        expect(day?.status).toBe('partial');
        expect(day?.lines).toEqual([
            'Aprobada: salida 16:30.',
            'No aprobada: entrada 07:00. Recursos Humanos: «La pantalla registró su llegada a las 07:55»',
        ]);
    });

    it('lists together what was resolved with the same words', () => {
        const [approved] = requestDays([
            request({ id: '1', status: 'approved' }),
            request({
                id: '2',
                status: 'approved',
                type: 'end',
                time: '18:58',
            }),
        ]);
        const [rejected] = requestDays([
            request({ id: '1', status: 'rejected', note: 'No' }),
            request({
                id: '2',
                status: 'rejected',
                type: 'end',
                time: '18:58',
                note: 'No',
            }),
        ]);

        expect(approved?.status).toBe('approved');
        expect(approved?.lines).toEqual([
            'Aprobada: entrada 08:56, salida 18:58.',
        ]);
        expect(rejected?.status).toBe('rejected');
        expect(rejected?.lines).toEqual([
            'No aprobada: entrada 08:56, salida 18:58. Recursos Humanos: «No»',
        ]);
    });

    it('keeps a day pending while one of it waits, saying what is already resolved', () => {
        const [day] = requestDays([
            request({ id: '1' }),
            request({
                id: '2',
                status: 'rejected',
                type: 'end',
                time: '06:58',
                note: null,
            }),
        ]);

        expect(day?.status).toBe('pending');
        expect(day?.lines).toEqual(['No aprobada: salida 06:58.']);
    });

    it('forgets what was rejected and then asked again and approved', () => {
        const [day] = requestDays([
            request({ id: '1', status: 'rejected', superseded: true }),
            request({ id: '2', status: 'approved', time: '09:00' }),
        ]);

        expect(day?.title).toBe('Miércoles 2 · 1 marca');
        expect(day?.status).toBe('approved');
        expect(day?.lines).toEqual(['Aprobada: entrada 09:00.']);
    });
});

describe('sheetTitle', () => {
    it('names the day the sheet corrects', () => {
        expect(sheetTitle('2026-12-02')).toBe('Corregir el miércoles 2');
        expect(sheetTitle('2026-11-08')).toBe('Corregir el domingo 8');
    });
});

describe('pendingSaid', () => {
    it('says the hours that wait on a day, in the order of the record; nothing for another day', () => {
        const requests = [
            request({ id: '2', type: 'end', time: '18:58', previous: '00:43' }),
            request({ id: '1', time: '08:56', previous: '00:36' }),
            request({ id: '3', status: 'approved', time: '10:00' }),
        ];

        expect(pendingSaid(requests, '2026-12-02')).toBe(
            'Corrección pendiente: pide 08:56 y 18:58',
        );
        expect(pendingSaid(requests, '2026-12-01')).toBeNull();
    });
});
