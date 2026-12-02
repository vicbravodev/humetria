import { describe, expect, it } from 'vitest';
import {
    MAX_EXTRA_CENTERS,
    addExtraCenter,
    extraCentersCaption,
    notBase,
} from '@/lib/attendance/person-centers';

const south = { value: 's', label: 'Planta Sur' };
const offices = { value: 'o', label: 'Oficinas Tijuana' };
const store = { value: 't', label: 'Tienda Centro' };
const port = { value: 'p', label: 'Puerto Ensenada' };

describe('addExtraCenter', () => {
    it('adds a center once, never the base, and at most three (criterio 4.2)', () => {
        expect(addExtraCenter([south], offices, 'b')).toEqual([south, offices]);
        expect(addExtraCenter([south], south, 'b')).toEqual([south]);
        expect(
            addExtraCenter([south], { value: 'b', label: 'Base' }, 'b'),
        ).toEqual([south]);
        expect(addExtraCenter([south, offices, store], port, 'b')).toEqual([
            south,
            offices,
            store,
        ]);
        expect(MAX_EXTRA_CENTERS).toBe(3);
    });
});

describe('notBase', () => {
    it('leaves the base and the centers already chosen out of the options', () => {
        expect(
            notBase([south, offices, { value: 'b', label: 'Base' }], 'b', [
                offices,
            ]),
        ).toEqual([south]);
    });
});

describe('extraCentersCaption', () => {
    it('says where the person marks, in plain words', () => {
        expect(extraCentersCaption([], 'Planta Norte')).toBe(
            'Solo marca en Planta Norte, su centro.',
        );
        expect(extraCentersCaption([south], 'Planta Norte')).toBe(
            'Además de Planta Norte, puede marcar en 1 centro.',
        );
        expect(extraCentersCaption([south, offices], 'Planta Norte')).toBe(
            'Además de Planta Norte, puede marcar en 2 centros.',
        );
    });
});
