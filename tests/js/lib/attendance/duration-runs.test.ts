import { describe, expect, it } from 'vitest';
import { durationRuns } from '@/lib/attendance/punch-confirm';

describe('durationRuns, the amounts of hours a line must not break', () => {
    it('cuts out each amount whole, with the period that ends it', () => {
        expect(
            durationRuns('Está en su comida y lleva 4 h 58 min de 8 h. Si va'),
        ).toEqual([
            { text: 'Está en su comida y lleva ', whole: false },
            { text: '4 h 58 min', whole: true },
            { text: ' de ', whole: false },
            { text: '8 h.', whole: true },
            { text: ' Si va', whole: false },
        ]);
    });

    it('takes minutes alone, and leaves a text with no amount as it is', () => {
        expect(durationRuns('Lleva 45 min.')).toEqual([
            { text: 'Lleva ', whole: false },
            { text: '45 min.', whole: true },
        ]);
        expect(durationRuns('Todavía no completa su jornada.')).toEqual([
            { text: 'Todavía no completa su jornada.', whole: false },
        ]);
    });
});
