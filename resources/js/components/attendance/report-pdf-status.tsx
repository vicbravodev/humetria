import { router, usePoll } from '@inertiajs/react';
import { FileDown, RotateCw } from 'lucide-react';
import Notice from '@/components/humetria/notice';
import { Button } from '@/components/ui/button';
import { pdfNotice } from '@/lib/attendance/report-pdf';
import type { ReportPdf } from '@/types';

/** While the PDF is prepared the page asks for its state only, every few seconds. */
function PdfPoll() {
    usePoll(4000, { only: ['pdf'] });

    return null;
}

/**
 * The PDF of the report the person asked for (Asistencia — 2026-12-16): being prepared, ready to download for 24 hours,
 * or failed with a way to try again. Announced, since it appears after something the person did.
 */
export default function ReportPdfStatus({
    pdf,
    pdfUrl,
    period,
}: {
    pdf: ReportPdf;
    pdfUrl: string | null;
    period: { from: string; to: string };
}) {
    const notice = pdfNotice(pdf, period);
    const action =
        pdf.downloadUrl !== null ? (
            <Button asChild size="sm">
                <a href={pdf.downloadUrl} download>
                    <FileDown aria-hidden />
                    Descargar PDF
                </a>
            </Button>
        ) : pdf.status === 'failed' && pdfUrl !== null ? (
            <Button
                size="sm"
                variant="outline"
                onClick={() =>
                    router.post(pdfUrl, {}, { preserveScroll: true })
                }
            >
                <RotateCw aria-hidden />
                Intentar de nuevo
            </Button>
        ) : undefined;

    return (
        <Notice
            tone={notice.tone}
            role="status"
            data-test="report-pdf-status"
            action={action}
        >
            {pdf.status === 'preparing' && <PdfPoll />}
            <p>
                {notice.lead !== null && <strong>{notice.lead}</strong>}{' '}
                {notice.text}
            </p>
        </Notice>
    );
}
