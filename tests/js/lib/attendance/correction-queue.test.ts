import { describe, expect, it } from 'vitest';
import {
    askText,
    offlineKnown,
    queuePosition,
    requestQuery,
    waitText,
    waitUrgency,
} from '@/lib/attendance/correction-queue';
import { item } from './correction-fixture';

describe('waitText', () => {
    it('says the days a request waits, in short', () => {
        expect(waitText(0)).toBe('Hoy');
        expect(waitText(1)).toBe('1 día');
        expect(waitText(4)).toBe('4 días');
    });
});

describe('waitUrgency', () => {
    it('calls a request of today new', () => {
        expect(waitUrgency(0)).toEqual({
            label: 'Nueva',
            variant: 'secondary',
        });
    });

    it('says a request waits, without alarm, up to three days', () => {
        expect(waitUrgency(1)).toEqual({
            label: 'En espera',
            variant: 'warning',
        });
        expect(waitUrgency(3)).toEqual({
            label: 'En espera',
            variant: 'warning',
        });
    });

    it('raises a request that waits more than three days', () => {
        expect(waitUrgency(4)).toEqual({
            label: 'Más de 3 días',
            variant: 'destructive',
        });
    });
});

describe('askText', () => {
    const ask = (...items: ReturnType<typeof item>[]) =>
        askText({ day: '2026-12-02', items });

    it('says one forgotten mark as one to add, from nothing to the time asked', () => {
        expect(ask(item('a', 'start', '09:00'))).toEqual({
            title: 'Agregar su entrada del miércoles 2',
            change: 'Sin entrada → 09:00',
        });
    });

    it('says one changed hour from the one it had to the one asked', () => {
        expect(ask(item('a', 'end', '18:05', '17:00'))).toEqual({
            title: 'Corregir su salida del miércoles 2',
            change: '17:00 → 18:05',
        });
    });

    it('says a whole day by its stretch, before and asked', () => {
        expect(
            ask(
                item('a', 'start', '08:56', '00:36'),
                item('b', 'break_start', '12:58', '00:37'),
                item('c', 'end', '18:58', '00:43'),
            ),
        ).toEqual({
            title: 'Corregir el miércoles 2 · 3 marcas',
            change: '00:36–00:43 → 08:56–18:58',
        });
    });

    it('says what changes and what is added apart, and a day of marks added as such', () => {
        expect(
            ask(
                item('a', 'start', '07:50', '07:55'),
                item('b', 'end', '16:30'),
            ),
        ).toEqual({
            title: 'Corregir el miércoles 2 · 2 marcas',
            change: '07:55 → 07:50 · agrega salida 16:30',
        });
        expect(
            ask(item('a', 'start', '09:00'), item('b', 'end', '18:00')),
        ).toEqual({
            title: 'Agregar el miércoles 2 · 2 marcas',
            change: 'agrega entrada 09:00 y salida 18:00',
        });
    });
});

describe('queuePosition', () => {
    const page = {
        data: [{ id: 'a' }, { id: 'b' }, { id: 'c' }],
        from: 26,
        total: 60,
    };

    it('counts the one in view among all and names its neighbours on the page', () => {
        expect(queuePosition(page, 'b')).toEqual({
            position: 27,
            total: 60,
            previous: 'a',
            next: 'c',
        });
    });

    it('has no neighbour past the ends of the page', () => {
        expect(queuePosition(page, 'a')).toMatchObject({
            previous: null,
            next: 'b',
        });
        expect(queuePosition(page, 'c')).toMatchObject({
            previous: 'b',
            next: null,
        });
    });

    it('has no position for one that is not on the page', () => {
        expect(queuePosition(page, 'z')).toBeNull();
        expect(queuePosition(page, null)).toBeNull();
    });
});

describe('offlineKnown', () => {
    it('says the time counted and what bounded it', () => {
        expect(
            offlineKnown({ countedAt: '2026-11-27 07:50', basis: 'qr_window' }),
        ).toBe('Cuenta 07:50 · dentro de la ventana del QR');
        expect(
            offlineKnown({
                countedAt: '2026-11-27 07:50',
                basis: 'declared_interval',
            }),
        ).toBe('Cuenta 07:50 · dentro del tiempo sin conexión probado');
    });
});

describe('requestQuery', () => {
    it('opens a request keeping the tab, the search and the page of the list', () => {
        expect(
            requestQuery({ q: 'Ana', status: 'approved', page: 2 }, 'r1'),
        ).toEqual({ status: 'approved', q: 'Ana', page: '2', request: 'r1' });
    });

    it('leaves out the first page and the filter of the other tabs', () => {
        expect(
            requestQuery(
                { q: '', status: 'offline', flags: 'none', page: 1 },
                'm1',
            ),
        ).toEqual({ status: 'offline', flags: 'none', request: 'm1' });
    });
});
