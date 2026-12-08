import { useState } from 'react';
import type { MarkType } from '@/lib/attendance/next-step';
import { needsScanFirst } from '@/lib/attendance/punch-view';
import { workerSlug } from '@/lib/pwa/sw-rules';

/**
 * A policy that asks for the code on a mark: tapping it reads the screen's code first, and the key comes after. `start` marks
 * or opens the reader; the code read is kept (`onCode`) and the mark goes with it.
 */
export function useScanFirst({
    qrTypes,
    hasCode,
    onMark,
    onCode,
}: {
    qrTypes: string[] | null;
    hasCode: boolean;
    onMark: (type: MarkType, scanned?: string) => void;
    onCode: (code: string) => void;
}) {
    const [scanning, setScanning] = useState<MarkType | null>(null);
    const slug = workerSlug(location.pathname);

    return {
        slug,
        /** The mark whose code is being read; null while the reader is closed. */
        scanning: slug === null ? null : scanning,
        start: (type: MarkType) =>
            slug !== null && needsScanFirst(qrTypes, type, hasCode)
                ? setScanning(type)
                : onMark(type),
        read: (code: string, type: MarkType) => {
            setScanning(null);
            onCode(code);
            onMark(type, code);
        },
        close: () => setScanning(null),
    };
}
