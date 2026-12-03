import { Badge } from '@/components/ui/badge';
import { DOCUMENT_STATUS, rejectionText } from '@/lib/hiring/onboarding-files';
import type { OnboardingDocumentRow } from '@/types';

/** What was already decided about the document seen: its state and, if it went back, why. */
export default function DocumentViewerVerdict({
    document,
}: {
    document: OnboardingDocumentRow;
}) {
    const status = DOCUMENT_STATUS[document.status];

    return (
        <div className="flex flex-wrap items-center justify-center gap-2 text-sm sm:justify-start">
            <Badge variant={status.variant}>{status.label}</Badge>
            {document.rejection !== null && (
                <span>{rejectionText(document.rejection)}</span>
            )}
        </div>
    );
}
