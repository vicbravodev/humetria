import { describe, expect, it } from 'vite-plus/test';

import { accentNote } from '@/lib/accent-note';

const navy = '#1f3a8a';

describe('accentNote', () => {
    it('says the accent is used as picked when no mode moved it', () => {
        expect(
            accentNote(
                navy,
                { shown: navy, picked: 10.3, reached: 10.3 },
                { shown: navy, picked: 10.3, reached: 10.3 },
            ),
        ).toBe(
            'Se lee bien en claro y en oscuro: lo usamos tal como lo elegiste.',
        );
    });

    it('tells, for each mode that moved it, to what color and from which contrast to which', () => {
        expect(
            accentNote(
                navy,
                { shown: navy, picked: 10.3, reached: 10.3 },
                { shown: '#7989b9', picked: 1.8, reached: 5.3 },
            ),
        ).toBe(
            'En modo oscuro lo aclaramos a #7989B9: tu color se lee a 1.8 a 1 y este llega a 5.3 a 1. En modo claro se queda como lo elegiste.',
        );
        expect(
            accentNote(
                '#ffee00',
                { shown: '#6b6400', picked: 1.2, reached: 5.9 },
                { shown: '#ffee00', picked: 15.1, reached: 15.1 },
            ),
        ).toBe(
            'En modo claro lo ajustamos a #6B6400: tu color se lee a 1.2 a 1 y este llega a 5.9 a 1. En modo oscuro se queda como lo elegiste.',
        );
    });

    it('tells both when both moved', () => {
        expect(
            accentNote(
                '#888888',
                { shown: '#767676', picked: 3.5, reached: 4.5 },
                { shown: '#8c8c8c', picked: 4.4, reached: 4.6 },
            ),
        ).toBe(
            'En modo claro lo ajustamos a #767676: tu color se lee a 3.5 a 1 y este llega a 4.5 a 1. En modo oscuro lo aclaramos a #8C8C8C: tu color se lee a 4.4 a 1 y este llega a 4.6 a 1.',
        );
    });
});
