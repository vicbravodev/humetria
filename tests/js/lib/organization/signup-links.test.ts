import { describe, expect, it } from 'vite-plus/test';

import {
    expiresOn,
    pendingSentence,
    requestsLine,
    validUntil,
} from '@/lib/organization/signup-links';

describe('pendingSentence', () => {
    it('says how many wait in the company and where, the busiest center first', () => {
        expect(
            pendingSentence({
                total: 15,
                centers: [
                    { name: 'Planta Apodaca', count: 12 },
                    { name: 'Planta Escobedo', count: 3 },
                ],
            }),
        ).toEqual({
            lead: '15 solicitudes',
            rest: 'esperan tu revisión: 12 de Planta Apodaca y 3 de Planta Escobedo.',
        });
    });

    it('speaks of one request in the singular', () => {
        expect(
            pendingSentence({
                total: 1,
                centers: [{ name: 'Oficinas Monterrey', count: 1 }],
            }),
        ).toEqual({
            lead: '1 solicitud',
            rest: 'espera tu revisión: 1 de Oficinas Monterrey.',
        });
    });

    it('joins three centers or more as a list', () => {
        expect(
            pendingSentence({
                total: 6,
                centers: [
                    { name: 'A', count: 3 },
                    { name: 'B', count: 2 },
                    { name: 'C', count: 1 },
                ],
            }).rest,
        ).toBe('esperan tu revisión: 3 de A, 2 de B y 1 de C.');
    });
});

describe('requestsLine', () => {
    it('counts what waits and what was approved', () => {
        expect(requestsLine({ pending: 12, approved: 34 })).toEqual({
            pending: '12 por revisar',
            approved: '34 aprobadas',
        });
    });

    it('says nothing waits, and names one approved in the singular', () => {
        expect(requestsLine({ pending: 0, approved: 1 })).toEqual({
            pending: 'Nada por revisar',
            approved: '1 aprobada',
        });
    });
});

describe('expiresOn', () => {
    it('writes the day and the short month, without the year', () => {
        expect(expiresOn('2026-12-19')).toBe('19 dic');
        expect(expiresOn('2027-01-02')).toBe('2 ene');
    });
});

describe('validUntil', () => {
    it('says how many days a new link lasts and until which day, counted from today', () => {
        expect(validUntil(14, new Date(2026, 11, 12, 10, 0))).toBe(
            '14 días, hasta el 26 de diciembre',
        );
    });
});
