import { describe, expect, it } from 'vite-plus/test';
import {
    disputeWords,
    emptyWeek,
    requestWords,
} from '@/lib/attendance/person-words';

describe('disputeWords', () => {
    const week = {
        status: 'disputed',
        disputed: true,
        disputeReason: 'Salí a las 18:00.',
        resolution: null,
    };

    it('quotes the person and, once resolved, RH, to whoever manages the registro', () => {
        expect(disputeWords(week)).toEqual({
            text: 'Objetó la semana: «Salí a las 18:00.».',
            tone: 'warning',
        });
        expect(
            disputeWords({
                ...week,
                status: 'pending',
                resolution: 'Corregimos su salida.',
            }),
        ).toEqual({
            text: 'Objetó la semana: «Salí a las 18:00.». RH le respondió: «Corregimos su salida.».',
            tone: 'info',
        });
    });

    it('tells whoever only reads that the week was disputed and whether RH resolved it, never the words (M4)', () => {
        const read = { ...week, disputeReason: null, resolution: null };

        expect(disputeWords(read)).toEqual({
            text: 'Objetó la semana.',
            tone: 'warning',
        });
        expect(disputeWords({ ...read, status: 'pending' })).toEqual({
            text: 'Objetó la semana y RH ya la resolvió.',
            tone: 'info',
        });
    });

    it('says nothing of a week never disputed', () => {
        expect(
            disputeWords({
                status: 'pending',
                disputed: false,
                disputeReason: null,
                resolution: null,
            }),
        ).toBeNull();
    });
});

describe('requestWords', () => {
    it('quotes what the person asked and RH answered', () => {
        expect(
            requestWords({
                reason: 'Olvidé marcar.',
                note: 'Trae el comprobante.',
            }),
        ).toEqual({
            said: 'Dice: «Olvidé marcar.»',
            answered: 'RH respondió: «Trae el comprobante.»',
        });
    });

    it('says nothing in their words to whoever only reads, never an empty quote (M4)', () => {
        expect(requestWords({ reason: null, note: null })).toEqual({
            said: null,
            answered: null,
        });
    });
});

describe('emptyWeek', () => {
    it('says a week with no marks may be a day to work', () => {
        expect(
            emptyWeek('pending', 'Ana López', 'Semana del 2 al 8 de noviembre'),
        ).toEqual({
            title: 'Sin marcas esta semana',
            text: 'Ana López no marcó semana del 2 al 8 de noviembre. Revisa si esos días le tocaba trabajar.',
        });
    });

    it('says a week away is no week to answer (#240)', () => {
        expect(
            emptyWeek('away', 'Ana López', 'Semana del 2 al 8 de noviembre'),
        ).toEqual({
            title: 'Ausente esta semana',
            text: 'Ana López estuvo de vacaciones o con permiso y no marcó: no tiene semana que responder.',
        });
    });
});
