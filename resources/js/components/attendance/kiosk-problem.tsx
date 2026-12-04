import { TriangleAlert, WifiOff } from 'lucide-react';
import KioskStepFrame from '@/components/attendance/kiosk-step-frame';
import ToneTile from '@/components/humetria/tone-tile';
import { Button } from '@/components/ui/button';
import { kioskProblem } from '@/lib/attendance/kiosk-flow';

/**
 * What stopped the tablet, in words for the person, with a way out: try again with the same badge, or leave. Every badge or
 * PIN that fails gets the same words (criterio 5.5).
 */
export default function KioskProblem({
    reason,
    idle,
    onRetry,
    onLeave,
}: {
    reason: string;
    idle: string | null;
    onRetry: () => void;
    onLeave: () => void;
}) {
    const { title, text } = kioskProblem(reason);

    return (
        <KioskStepFrame title={title} lead={text} idle={idle}>
            <div className="order-first">
                <ToneTile
                    icon={reason === 'offline' ? WifiOff : TriangleAlert}
                    tone="warning"
                    size="lg"
                />
            </div>
            <div className="flex w-full max-w-sm flex-col gap-3">
                <Button size="lg" className="h-14 text-lead" onClick={onRetry}>
                    Intentar de nuevo
                </Button>
                <Button
                    variant="outline"
                    size="lg"
                    className="h-14 text-lead"
                    onClick={onLeave}
                >
                    Salir
                </Button>
            </div>
        </KioskStepFrame>
    );
}
