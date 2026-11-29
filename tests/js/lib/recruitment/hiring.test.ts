import { describe, expect, it } from 'vitest';
import {
    requisitionLine,
    requisitionTag,
    vacancyLine,
} from '@/lib/recruitment/hiring';

const asked = {
    title: 'Electricista',
    openings: 1,
    requestedOn: '2026-11-24',
    decidedOn: null,
    note: null,
};

describe('the requisitions of a boss in the portal', () => {
    it('says where each one stands, in usted', () => {
        expect(requisitionTag('pending')).toEqual({
            label: 'Esperando a RH',
            variant: 'warning',
        });
        expect(requisitionTag('changes_requested')).toEqual({
            label: 'RH le pide un cambio',
            variant: 'warning',
        });
        expect(requisitionTag('approved').label).toBe('Aprobada');
        expect(requisitionTag('rejected').label).toBe('Rechazada');
        expect(requisitionTag('withdrawn').label).toBe('Retirada');
    });

    it('says when it was asked for or answered', () => {
        expect(requisitionLine({ ...asked, status: 'pending' })).toBe(
            'La pidió el 24 de noviembre de 2026',
        );
        expect(
            requisitionLine({
                ...asked,
                status: 'approved',
                decidedOn: '2026-10-25',
            }),
        ).toBe('Aprobada el 25 de octubre de 2026: ya es vacante');
        expect(
            requisitionLine({
                ...asked,
                status: 'rejected',
                decidedOn: '2026-11-26',
            }),
        ).toBe('Rechazada el 26 de noviembre de 2026');
        expect(requisitionLine({ ...asked, status: 'changes_requested' })).toBe(
            'Cámbiela y mándela de nuevo',
        );
        expect(requisitionLine({ ...asked, status: 'withdrawn' })).toBe(
            'La retiró',
        );
    });
});

describe('the vacancies of a boss in the portal', () => {
    it('counts the candidates and the openings filled', () => {
        expect(vacancyLine({ candidates: 7, openings: 3, filled: 1 })).toBe(
            '7 candidatos · 1 de 3 plazas cubiertas',
        );
        expect(vacancyLine({ candidates: 1, openings: 1, filled: 0 })).toBe(
            '1 candidato · 0 de 1 plaza cubierta',
        );
        expect(vacancyLine({ candidates: 0, openings: 2, filled: 0 })).toBe(
            'Sin candidatos todavía · 0 de 2 plazas cubiertas',
        );
    });

    it('leaves the openings out while the vacancy has none', () => {
        expect(vacancyLine({ candidates: 2, openings: 0, filled: 0 })).toBe(
            '2 candidatos',
        );
    });
});
