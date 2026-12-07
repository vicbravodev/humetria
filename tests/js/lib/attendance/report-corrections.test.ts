import { describe, expect, it } from 'vitest';

import {
    correctionsSummary,
    groupCorrections,
} from '@/lib/attendance/report-corrections';

const change = (text: string, requested: boolean, reason: string) => ({
    change: text,
    requested,
    reason,
});

describe('the corrections of a day', () => {
    it('are told together when the same one asked them for the same reason, in the order they came', () => {
        expect(
            groupCorrections([
                change('Marca agregada: inicio 08:00', true, 'Me la quitaron'),
                change('Hora corregida de 00:37 a 13:00', true, 'Me equivoqué'),
                change('Marca anulada: inicio 08:36', false, 'Me equivoqué'),
                change('Hora corregida de 00:39 a 14:00', true, 'Me equivoqué'),
            ]),
        ).toEqual([
            {
                requested: true,
                reason: 'Me la quitaron',
                changes: ['Marca agregada: inicio 08:00'],
            },
            {
                requested: true,
                reason: 'Me equivoqué',
                changes: [
                    'Hora corregida de 00:37 a 13:00',
                    'Hora corregida de 00:39 a 14:00',
                ],
            },
            {
                requested: false,
                reason: 'Me equivoqué',
                changes: ['Marca anulada: inicio 08:36'],
            },
        ]);
    });

    it('say folded how many there are and who asked for them', () => {
        const asked = change('a', true, 'r');
        const rh = change('b', false, 'r');

        expect(correctionsSummary([asked])).toBe(
            '1 corrección · a petición de la persona',
        );
        expect(correctionsSummary([rh, rh])).toBe('2 correcciones · por RH');
        expect(correctionsSummary([asked, asked, rh])).toBe(
            '3 correcciones · 2 a petición de la persona, 1 por RH',
        );
    });
});
