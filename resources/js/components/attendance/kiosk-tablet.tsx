import KioskBadgeStep from '@/components/attendance/kiosk-badge-step';
import KioskPersonStep from '@/components/attendance/kiosk-person-step';
import KioskPinStep from '@/components/attendance/kiosk-pin-step';
import KioskProblem from '@/components/attendance/kiosk-problem';
import { useIdleRest } from '@/hooks/use-idle-rest';
import type { KioskBadge } from '@/hooks/use-kiosk-badge';
import { idleSeconds } from '@/lib/attendance/kiosk-flow';

/** Steps that always say when they clear; the others only in their last ten seconds. */
const TOLD = ['greeting', 'marked', 'week'];

function idleText(step: string, left: number | null): string | null {
    if (left === null || (!TOLD.includes(step) && left > 10)) {
        return null;
    }

    return step === 'marked'
        ? `La pantalla se limpia en ${left} s.`
        : `Si no toca nada en ${left} s, vuelve al código del centro.`;
}

/**
 * The center's tablet with a badge and a PIN, step by step (board «Sin teléfono»), in place of the QR while a person uses it.
 * Each step clears back to the QR after a while without a touch, and with it everything the tablet held of the person.
 */
export default function KioskTablet({
    tablet,
    hour,
    signUrl,
}: {
    tablet: KioskBadge;
    hour: number;
    signUrl: string;
}) {
    const { view, busy } = tablet;
    const left = useIdleRest(
        idleSeconds(
            view.step,
            view.step === 'week' &&
                view.week.canDispute &&
                tablet.reason !== '',
        ),
        view.step,
        tablet.rest,
    );
    const idle = idleText(view.step, left);

    if (view.step === 'badge') {
        return (
            <KioskBadgeStep
                again={view.again}
                kept={view.kept === true}
                idle={idle}
                onBadge={tablet.badge}
                onCancel={tablet.rest}
            />
        );
    }

    if (view.step === 'pin') {
        return (
            <KioskPinStep
                purpose={view.purpose}
                busy={busy}
                idle={idle}
                onPin={tablet.pin}
                onFirstTime={tablet.firstTime}
                onCancel={tablet.rest}
            />
        );
    }

    if (view.step === 'problem') {
        return (
            <KioskProblem
                reason={view.reason}
                idle={idle}
                onRetry={tablet.retry}
                onLeave={tablet.rest}
            />
        );
    }

    return (
        <KioskPersonStep
            tablet={tablet}
            hour={hour}
            idle={idle}
            signUrl={signUrl}
        />
    );
}
