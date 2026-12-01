import { describe, expect, it } from 'vitest';
import { documentTitle, pageTitle } from '@/lib/document-title';

describe('documentTitle', () => {
    it('puts the brand after the title of a page', () => {
        expect(documentTitle('Empleados', 'Humetría')).toBe(
            'Empleados - Humetría',
        );
    });

    it('keeps a title that already starts with the brand as the whole title', () => {
        expect(documentTitle('Humetría: NOM-035 y más', 'Humetría')).toBe(
            'Humetría: NOM-035 y más',
        );
    });

    it('is the brand alone when the page has no title', () => {
        expect(documentTitle('', 'Humetría')).toBe('Humetría');
    });

    it('does not take a title that only contains the brand for one that starts with it', () => {
        expect(documentTitle('Qué es Humetría', 'Humetría')).toBe(
            'Qué es Humetría - Humetría',
        );
    });
});

describe('pageTitle', () => {
    const acme = { brand: { name: 'Acme', css: null } };

    it('names the company of the page after the title, inside a company', () => {
        expect(pageTitle('Asistencia', acme, 'Humetría')).toBe(
            'Asistencia · Acme',
        );
    });

    it('is the company alone when the page has no title, and keeps a title that already starts with it', () => {
        expect(pageTitle('', acme, 'Humetría')).toBe('Acme');
        expect(pageTitle('Acme: empleos', acme, 'Humetría')).toBe(
            'Acme: empleos',
        );
    });

    it('does not name the company twice when the title already ends with it', () => {
        expect(pageTitle('Entra a Acme', acme, 'Humetría')).toBe(
            'Entra a Acme',
        );
        expect(pageTitle('Planta Norte · Acme', acme, 'Humetría')).toBe(
            'Planta Norte · Acme',
        );
    });

    it("keeps the app's name on a page of no company", () => {
        expect(pageTitle('Entrar', { brand: null }, 'Humetría')).toBe(
            'Entrar - Humetría',
        );
        expect(pageTitle('Entrar', {}, 'Humetría')).toBe('Entrar - Humetría');
        expect(pageTitle('Entrar', null, 'Humetría')).toBe('Entrar - Humetría');
    });

    it('leaves a public page of search engines as it is, even of a company (its title is the one Google reads)', () => {
        expect(
            pageTitle(
                'Empleos',
                { ...acme, seo: { title: 'Empleos' } },
                'Humetría',
            ),
        ).toBe('Empleos - Humetría');
    });
});
