import { useState } from 'react';
import type { MarkType } from '@/lib/attendance/next-step';
import { needsScanFirst } from '@/lib/attendance/punch-view';
import { workerSlug } from '@/lib/pwa/sw-rules';

/**
 * A policy that asks for the code on a mark: tapping it reads the screen's code first, and the key comes after. `start` marks
 * or opens the reader; the code read is kept (`onCode`) and the mark goes with it. `afresh` (a return, sent after its reason
 * was written) reads the code again when the one in hand was read in the app: it lasts 30 to 60 seconds, while the code
 * Marcar opened with lasts this browser some minutes on the server.
 */
export function useScanFirst({
    qrTypes,
    scannedAt,
    readInApp,
    onMark,
    onCode,
}: {
    qrTypes: string[] | null;
    /** When the code Marcar opened with was read; null for none. */
    scannedAt: string | null;
    readInApp: boolean;
    onMark: (type: MarkType, scanned?: string) => void;
    onCode: (code: string) => void;
}) {
    const [scanning, setScanning] = useState<MarkType | null>(null);
    const slug = workerSlug(location.pathname);

    return {
        slug,
        /** The mark whose code is being read; null while the reader is closed. */
        scanning: slug === null ? null : scanning,
        start: (type: MarkType, afresh = false) => {
            // A code read in the app does not outlast writing a reason: a return reads it again.
            const hasCode =
                (readInApp && !afresh) || (!readInApp && scannedAt !== null);

            if (slug !== null && needsScanFirst(qrTypes, type, hasCode)) {
                setScanning(type);
            } else {
                onMark(type);
            }
        },
        read: (code: string, type: MarkType) => {
            setScanning(null);
            onCode(code);
            onMark(type, code);
        },
        close: () => setScanning(null),
    };
}
