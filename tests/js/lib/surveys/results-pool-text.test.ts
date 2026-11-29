import { describe, expect, it } from 'vite-plus/test';

import { poolText } from '@/lib/surveys/results-text';

describe('what a sum says under its filter', () => {
    it('asks for fields, or for a value, before it sums', () => {
        expect(
            poolText({
                fields: 0,
                value: null,
                applications: 0,
                minGroup: 5,
            }),
        ).toContain('no tiene campos');
        expect(
            poolText({
                fields: 1,
                value: null,
                applications: 0,
                minGroup: 5,
            }),
        ).toBe(
            'Elige un campo y uno de sus valores para sumar las aplicaciones que lo tienen.',
        );
    });

    it('says how many it sums and, anonymous, that subtracting two sums reveals nothing', () => {
        expect(
            poolText({
                fields: 1,
                value: 'Laura Pérez',
                applications: 2,
                minGroup: 5,
            }),
        ).toMatch(
            /^Se suman 2 aplicaciones con resultados de Laura Pérez\. .*nunca descubre un grupo protegido\.$/,
        );
        expect(
            poolText({
                fields: 1,
                value: 'Laura Pérez',
                applications: 1,
                minGroup: null,
            }),
        ).toBe(
            'Se suma 1 aplicación con resultados de Laura Pérez. Se suma en vivo.',
        );
    });

    it('promises no protection when the sum has no minimum per group', () => {
        const text = poolText({
            fields: 1,
            value: 'Laura Pérez',
            applications: 2,
            minGroup: 1,
        });

        expect(text).toBe(
            'Se suman 2 aplicaciones con resultados de Laura Pérez. Cada pregunta suma las aplicaciones que la tienen.',
        );
        expect(text).not.toMatch(/proteg|mínimo/i);
    });
});
