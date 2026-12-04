import { Check } from 'lucide-react';
import KioskStepFrame from '@/components/attendance/kiosk-step-frame';
import ToneTile from '@/components/humetria/tone-tile';
import { Button } from '@/components/ui/button';
import { flagText, markedTitle } from '@/lib/attendance/kiosk-flow';

/**
 * The mark taken (board «Sin teléfono»): what and at what time, where (at this center, of visit or away from the person's
 * center), the way to their week, and when the screen clears by itself.
 */
export default function KioskMarked({
    type,
    time,
    flag,
    busy,
    idle,
    onWeek,
    onLeave,
}: {
    type: string;
    time: string;
    flag: string | null;
    busy: boolean;
    idle: string | null;
    onWeek: () => void;
    onLeave: () => void;
}) {
    return (
        <KioskStepFrame
            title={markedTitle(type, time)}
            lead={flagText(flag)}
            idle={idle}
        >
            <div role="status" className="order-first">
                <ToneTile icon={Check} tone="ok" size="lg" />
                <span className="sr-only">{markedTitle(type, time)}</span>
            </div>
            <div className="flex w-full max-w-md flex-col gap-3">
                <Button
                    variant="outline"
                    size="lg"
                    className="h-14 text-lead"
                    disabled={busy}
                    onClick={onWeek}
                >
                    Ver mi semana
                </Button>
                <Button
                    variant="ghost"
                    size="lg"
                    className="h-14 text-lead"
                    onClick={onLeave}
                >
                    Terminar
                </Button>
            </div>
        </KioskStepFrame>
    );
}
