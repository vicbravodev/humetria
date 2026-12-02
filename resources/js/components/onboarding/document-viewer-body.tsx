import { useState } from 'react';
import DocumentViewerFallback from '@/components/onboarding/document-viewer-fallback';
import DocumentViewerPhoto from '@/components/onboarding/document-viewer-photo';
import { useIsMobile } from '@/hooks/use-mobile';
import { viewerBody } from '@/lib/hiring/onboarding-files';
import type { OnboardingDocumentRow } from '@/types';

/** What was handed in, painted in the review window: the photo, the PDF in the browser's reader, or why it is not there. */
export default function DocumentViewerBody({
    name,
    preview,
    url,
}: {
    name: string;
    preview: OnboardingDocumentRow['preview'];
    url: string;
}) {
    const mobile = useIsMobile();
    const [failed, setFailed] = useState(false);
    const body = viewerBody(preview, !mobile && navigator.pdfViewerEnabled);

    return (
        <div
            data-viewer
            className={`flex flex-col items-center justify-center gap-3 overflow-hidden rounded-lg border bg-muted text-center ${body === 'download-only' ? 'py-10' : 'h-[min(44dvh,480px)] sm:h-[min(56dvh,480px)]'}`}
        >
            {body === 'frame' && (
                <iframe src={url} title={name} className="size-full" />
            )}
            {body === 'image' && !failed && (
                <DocumentViewerPhoto
                    name={name}
                    url={url}
                    onError={() => setFailed(true)}
                />
            )}
            {body !== 'frame' && (body !== 'image' || failed) && (
                <DocumentViewerFallback
                    reason={body}
                    url={url}
                    onRetry={() => setFailed(false)}
                />
            )}
        </div>
    );
}
