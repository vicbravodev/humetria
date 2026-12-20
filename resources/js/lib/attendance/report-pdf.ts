import { weekTitle } from '@/lib/attendance/week-text';
import type { ReportPdf } from '@/types';

export type PdfNotice = {
    tone: 'info' | 'warning';
    /** The fact the notice starts with, in bold; none while it is being prepared. */
    lead: string | null;
    text: string;
};

/**
 * What the report page says of the PDF it is preparing (Asistencia — 2026-12-16, its three states): being prepared, with
 * the period; ready, with its folio and pages for 24 hours; or failed, with the CSV and the JSON as the same data.
 */
export function pdfNotice(
    pdf: Pick<ReportPdf, 'status' | 'folio' | 'pages'>,
    period: { from: string; to: string },
): PdfNotice {
    if (pdf.status === 'preparing') {
        const when = weekTitle(period.from, period.to);

        return {
            tone: 'info',
            lead: null,
            text: `Preparando el PDF ${when.charAt(0).toLowerCase()}${when.slice(1)}. Puedes seguir trabajando: te avisamos aquí y por correo cuando esté listo.`,
        };
    }

    if (pdf.status === 'ready') {
        const pages = pdf.pages ?? 0;

        return {
            tone: 'info',
            lead: 'Tu PDF está listo.',
            text: `Folio ${pdf.folio ?? ''} · ${pages} ${pages === 1 ? 'página' : 'páginas'}. Se puede descargar durante 24 horas; después, se genera otro.`,
        };
    }

    return {
        tone: 'warning',
        lead: 'No pudimos preparar el PDF.',
        text: 'Inténtalo de nuevo; si se repite, el CSV y el JSON tienen los mismos datos y ya puedes descargarlos.',
    };
}
