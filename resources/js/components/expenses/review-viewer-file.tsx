import { useReceiptText } from '@/hooks/use-receipt-text';
import type { ReviewExpenseLine } from '@/types';

type Kind = ReviewExpenseLine['receipts'][number];

/** The file shown in the viewer at its size: the PDF in a frame, the photo, or the XML as text (never as a document). */
export default function ReviewViewerFile({
    shown,
    href,
    title,
}: {
    shown: Kind | null;
    href: (kind: Kind, inline?: boolean) => string;
    title: string;
}) {
    const xml = useReceiptText(shown === 'xml' ? href('xml') : null);

    return (
        <div className="flex min-h-[420px] items-center justify-center overflow-auto bg-muted p-4 md:p-8">
            {shown === 'pdf' && (
                <iframe
                    src={href('pdf', true)}
                    title={title}
                    className="h-full min-h-[420px] w-full rounded-sm border bg-card shadow-raised"
                />
            )}
            {shown === 'photo' && (
                <img
                    src={href('photo', true)}
                    alt={title}
                    className="max-h-full max-w-full object-contain shadow-raised"
                />
            )}
            {shown === 'xml' && (
                <pre className="h-full w-full overflow-auto rounded-sm border bg-card p-4 font-mono text-caption break-all whitespace-pre-wrap">
                    {xml === undefined
                        ? 'Leyendo el XML…'
                        : (xml ??
                          'No se pudo leer el XML. Descárgalo para verlo.')}
                </pre>
            )}
        </div>
    );
}
