import { useState } from 'react';
import KioskDisputeForm from '@/components/attendance/kiosk-dispute-form';
import { Button } from '@/components/ui/button';
import type { KioskWeek } from '@/lib/attendance/kiosk-badge';
import { confirmHelp } from '@/lib/attendance/kiosk-flow';

/**
 * Confirming the week or saying what is not right (criterio 5.2), signed with the badge and the PIN of this visit. While days
 * without cover or an open day block it, «Confirmar mi semana» is off and the line under it says why and who can help.
 */
export default function KioskWeekAnswer({
    week,
    reason,
    busy,
    onReason,
    onConfirm,
    onDispute,
}: {
    week: KioskWeek;
    reason: string;
    busy: boolean;
    onReason: (reason: string) => void;
    onConfirm: () => void;
    onDispute: () => void;
}) {
    const [disputing, setDisputing] = useState(reason !== '');
    const help = confirmHelp(week);
    const answerable = week.status === 'pending';

    if (disputing && week.canDispute) {
        return (
            <KioskDisputeForm
                reason={reason}
                busy={busy}
                onReason={onReason}
                onSend={onDispute}
                onCancel={() => {
                    onReason('');
                    setDisputing(false);
                }}
            />
        );
    }

    // Always on the screen, a line above it, while the days scroll under it (like the agreement's actions). The objection being
    // written flows with the page instead: the days it speaks of stay in view.
    return (
        <div
            data-kiosk-week-answer
            className="sticky bottom-0 z-10 flex flex-col gap-3 border-t bg-background pt-4 pb-3"
        >
            {answerable && (
                <Button
                    size="lg"
                    className="h-14 text-lead font-semibold"
                    disabled={busy || !week.canConfirm}
                    aria-describedby={
                        week.canConfirm ? undefined : 'kiosk-confirm-block'
                    }
                    onClick={onConfirm}
                >
                    Confirmar mi semana
                </Button>
            )}
            {help !== null && (
                <p
                    id="kiosk-confirm-block"
                    className="text-base text-pretty text-muted-foreground"
                >
                    {help}
                </p>
            )}
            {week.canDispute && (
                <Button
                    variant="outline"
                    size="lg"
                    className="h-14 text-lead"
                    disabled={busy}
                    onClick={() => setDisputing(true)}
                >
                    No estoy de acuerdo
                </Button>
            )}
        </div>
    );
}
