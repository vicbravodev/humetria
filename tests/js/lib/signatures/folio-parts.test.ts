import { describe, expect, it } from 'vitest';
import { folioParts } from '@/lib/signatures/folio-parts';

describe('folioParts', () => {
    it('marks the folio inside a line, so it never breaks at its hyphens', () => {
        expect(
            folioParts(
                'Firmada por Ana el 3 de marzo · Acta ACT-2026-DF37C600',
            ),
        ).toEqual([
            { text: 'Firmada por Ana el 3 de marzo · Acta ', folio: false },
            { text: 'ACT-2026-DF37C600', folio: true },
        ]);
        expect(folioParts('Fuerte · folio ACT-2026-0A1B2C3D · 3 mar')).toEqual([
            { text: 'Fuerte · folio ', folio: false },
            { text: 'ACT-2026-0A1B2C3D', folio: true },
            { text: ' · 3 mar', folio: false },
        ]);
    });

    it('leaves a line without a folio whole, and an empty one empty', () => {
        expect(folioParts('Confirmación sin firma')).toEqual([
            { text: 'Confirmación sin firma', folio: false },
        ]);
        expect(folioParts('')).toEqual([]);
    });
});
