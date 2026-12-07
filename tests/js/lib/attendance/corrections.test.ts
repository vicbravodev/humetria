import { describe, expect, it } from 'vitest';
import {
    correctionsQuery,
    shortMoment,
    waitingFor,
} from '@/lib/attendance/corrections';

describe('correctionsQuery', () => {
    it('sends only the text and a state other than pending', () => {
        expect(correctionsQuery({ q: '  ', status: 'pending' })).toEqual({});
        expect(correctionsQuery({ q: ' Ana ', status: 'rejected' })).toEqual({
            q: 'Ana',
            status: 'rejected',
        });
    });
});

describe('shortMoment', () => {
    it('reads the local time of the server as it is', () => {
        expect(shortMoment('2026-11-10 23:50')).toBe('10 nov · 23:50');
        expect(shortMoment('2026-01-02 09:00')).toBe('2 ene · 09:00');
    });
});

describe('waitingFor', () => {
    it('says how long a request waits', () => {
        expect(waitingFor(0)).toBe('hoy');
        expect(waitingFor(1)).toBe('ayer');
        expect(waitingFor(4)).toBe('hace 4 días');
    });
});

describe('correctionsQuery of the marks made without a connection', () => {
    it('keeps the tab and the filter of the marks with no flags', () => {
        expect(
            correctionsQuery({ q: '', status: 'offline', flags: 'none' }),
        ).toEqual({ status: 'offline', flags: 'none' });
        expect(correctionsQuery({ q: 'Ana', status: 'not_accepted' })).toEqual({
            q: 'Ana',
            status: 'not_accepted',
        });
    });

    it('does not send an empty filter, nor one the other tabs do not have', () => {
        expect(
            correctionsQuery({ q: '', status: 'offline', flags: '' }),
        ).toEqual({ status: 'offline' });
        expect(
            correctionsQuery({ q: '', status: 'pending', flags: 'none' }),
        ).toEqual({});
    });
});
