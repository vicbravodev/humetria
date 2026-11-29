import { describe, expect, it } from 'vite-plus/test';

import { poolText } from '@/lib/surveys/results-text';

describe('what a sum says under its filter', () => {
    it('asks for fields, or for a value, before it sums', () => {
        expect(
            poolText({
                fields: 0,
                value: null,
                applications: 0,
                anonymous: true,
            }),
        ).toContain('no tiene campos');
        expect(
            poolText({
                fields: 1,
                value: null,
                applications: 0,
                anonymous: true,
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
                anonymous: true,
            }),
        ).toMatch(
            /^Se suman 2 aplicaciones con resultados de Laura Pérez\. .*nunca descubre un grupo protegido\.$/,
        );
        expect(
            poolText({
                fields: 1,
                value: 'Laura Pérez',
                applications: 1,
                anonymous: false,
            }),
        ).toBe(
            'Se suma 1 aplicación con resultados de Laura Pérez. Se suma en vivo.',
        );
    });
});
