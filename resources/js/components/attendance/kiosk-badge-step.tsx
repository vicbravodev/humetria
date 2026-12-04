import { useCallback, useState } from 'react';
import KioskBadgeCamera from '@/components/attendance/kiosk-badge-camera';
import KioskBadgeTyped from '@/components/attendance/kiosk-badge-typed';
import KioskStepFrame from '@/components/attendance/kiosk-step-frame';
import Notice from '@/components/humetria/notice';
import { Button } from '@/components/ui/button';
import { kioskProblem } from '@/lib/attendance/kiosk-flow';

/**
 * The badge (board «Sin teléfono»): read with the camera that faces the person, or its number typed. Nothing of the person yet:
 * whoever finds a badge learns nothing from it. Without a camera, or without the permission to use it, typing always works.
 * After a ticket that died it says why the badge and the PIN are asked again, and, when a reason for the week waits, that it is kept.
 */
export default function KioskBadgeStep({
    again,
    kept,
    idle,
    onBadge,
    onCancel,
}: {
    again: boolean;
    /** A reason written for the week waits for the badge and the PIN again: said so, and only then. */
    kept: boolean;
    idle: string | null;
    onBadge: (code: string) => void;
    onCancel: () => void;
}) {
    const [typing, setTyping] = useState(false);
    const [noCamera, setNoCamera] = useState(false);
    const unavailable = useCallback(() => {
        setNoCamera(true);
        setTyping(true);
    }, []);

    return (
        <KioskStepFrame
            title={
                typing
                    ? 'Escriba el número de su gafete'
                    : 'Acerque su gafete a la cámara'
            }
            lead={
                typing
                    ? undefined
                    : 'Se lee solo. La tableta no muestra su nombre todavía.'
            }
            idle={idle}
        >
            {again && (
                <Notice tone="info" size="portal" className="text-left">
                    <span className="font-medium">
                        {kioskProblem('start_over').title}.
                    </span>{' '}
                    {kioskProblem('start_over').text}
                    {kept && ' Lo que haya escrito se conserva.'}
                </Notice>
            )}
            {noCamera && (
                <p className="text-base text-muted-foreground">
                    Esta tableta no puede usar su cámara: escriba el número.
                </p>
            )}
            {typing ? (
                <KioskBadgeTyped onBadge={onBadge} />
            ) : (
                <KioskBadgeCamera
                    onBadge={onBadge}
                    onUnavailable={unavailable}
                />
            )}
            <div className="flex w-full max-w-sm gap-3">
                {!typing && (
                    <Button
                        variant="outline"
                        size="lg"
                        className="h-14 flex-1 text-lead"
                        onClick={() => setTyping(true)}
                    >
                        Escribir mi número
                    </Button>
                )}
                <Button
                    variant="ghost"
                    size="lg"
                    className="h-14 flex-1 text-lead"
                    onClick={onCancel}
                >
                    Cancelar
                </Button>
            </div>
        </KioskStepFrame>
    );
}
