import { describe, expect, it } from 'vitest';
import { pdfNotice } from '@/lib/attendance/report-pdf';

const period = { from: '2026-11-23', to: '2026-11-29' };

describe('pdfNotice', () => {
    it('says the PDF is being prepared, for which period, and that it will tell here and by email', () => {
        expect(
            pdfNotice(
                { status: 'preparing', folio: null, pages: null },
                period,
            ),
        ).toEqual({
            tone: 'info',
            lead: null,
            text: 'Preparando el PDF del 23 al 29 de noviembre de 2026. Puedes seguir trabajando: te avisamos aquí y por correo cuando esté listo.',
        });
    });

    it("says a ready PDF's folio and pages, and that it lasts 24 hours", () => {
        expect(
            pdfNotice(
                { status: 'ready', folio: 'AST-2026-4F2A9C1D', pages: 9 },
                period,
            ),
        ).toEqual({
            tone: 'info',
            lead: 'Tu PDF está listo.',
            text: 'Folio AST-2026-4F2A9C1D · 9 páginas. Se puede descargar durante 24 horas; después, se genera otro.',
        });
        expect(
            pdfNotice(
                { status: 'ready', folio: 'AST-2026-4F2A9C1D', pages: 1 },
                period,
            ).text,
        ).toBe(
            'Folio AST-2026-4F2A9C1D · 1 página. Se puede descargar durante 24 horas; después, se genera otro.',
        );
    });

    it('says a failed PDF can be tried again, and that the CSV and the JSON carry the same data', () => {
        expect(
            pdfNotice({ status: 'failed', folio: null, pages: null }, period),
        ).toEqual({
            tone: 'warning',
            lead: 'No pudimos preparar el PDF.',
            text: 'Inténtalo de nuevo; si se repite, el CSV y el JSON tienen los mismos datos y ya puedes descargarlos.',
        });
    });

    it('names the months of a period across two', () => {
        expect(
            pdfNotice(
                { status: 'preparing', folio: null, pages: null },
                { from: '2026-11-30', to: '2026-12-06' },
            ).text,
        ).toContain('del 30 de noviembre al 6 de diciembre de 2026.');
    });
});
