import { useCallback, useEffect } from 'react';
import QrStatusLine from '@/components/attendance/qr-status-line';
import QrViewfinder from '@/components/attendance/qr-viewfinder';
import { useQrScanner } from '@/hooks/use-qr-scanner';
import type { ScanStatus } from '@/hooks/use-qr-scanner';
import { badgeCode } from '@/lib/attendance/kiosk-badge';
import { cn } from '@/lib/utils';

/** A text read is a badge, or it is not one (the QR of a screen, an address). */
function readBadge(text: string): { code: string } | 'unrecognized' {
    const code = badgeCode(text);

    return code === null ? 'unrecognized' : { code };
}

const TEXT: Partial<Record<ScanStatus, string>> = {
    opening: 'Abriendo la cámara…',
    scanning: 'Ponga el código de su gafete frente a la cámara.',
    unreadable: 'No se lee todavía. Acérquelo o aléjelo un poco, sin reflejos.',
    unrecognized: 'Ese código no es de un gafete. Use el de su gafete.',
};

/**
 * The tablet's camera, the one that faces the person, reading the code printed on their badge (board «Sin teléfono»): the
 * picture in a window with the corners of the reader of Marcar and one line of what to do. A tablet without a camera, or that
 * does not let the page use it, says so through `onUnavailable`: typing the number always works. The camera is off the moment
 * the badge is read or the step is left.
 */
export default function KioskBadgeCamera({
    onBadge,
    onUnavailable,
}: {
    onBadge: (code: string) => void;
    onUnavailable: () => void;
}) {
    const { videoRef, start, status } = useQrScanner({
        slug: '',
        onCode: onBadge,
        facing: 'selfie',
        read: readBadge,
    });
    const seeing = status !== 'idle' && TEXT[status] !== undefined;
    const problem = status === 'unreadable' || status === 'unrecognized';

    const showVideo = useCallback(
        (video: HTMLVideoElement | null) => {
            videoRef.current = video;

            if (video !== null) {
                void start();
            }
        },
        [videoRef, start],
    );

    useEffect(() => {
        if (status === 'denied' || status === 'unavailable') {
            onUnavailable();
        }
    }, [status, onUnavailable]);

    return (
        <div className="flex w-full flex-col items-center gap-3">
            <div className="relative flex aspect-square w-[min(100%,18rem,40dvh)] items-center justify-center overflow-hidden rounded-xl bg-muted">
                <video
                    ref={showVideo}
                    playsInline
                    muted
                    aria-label="Vista de la cámara"
                    className={cn(
                        'absolute inset-0 size-full -scale-x-100 object-cover',
                        !seeing && 'hidden',
                    )}
                />
                <div className="relative w-3/4">
                    <QrViewfinder state={problem ? 'problem' : 'looking'} />
                </div>
            </div>
            <QrStatusLine
                text={TEXT[status] ?? ''}
                opening={status === 'opening'}
                problem={problem}
                shown={seeing}
            />
        </div>
    );
}
