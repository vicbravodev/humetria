import KioskAgreementStep from '@/components/attendance/kiosk-agreement-step';
import KioskGreeting from '@/components/attendance/kiosk-greeting';
import KioskMarked from '@/components/attendance/kiosk-marked';
import KioskWeekStep from '@/components/attendance/kiosk-week-step';
import type { KioskBadge } from '@/hooks/use-kiosk-badge';

/** The steps after the PIN, once the tablet knows who it is: the agreement, the greeting, the mark taken and the week. */
export default function KioskPersonStep({
    tablet,
    hour,
    idle,
    signUrl,
}: {
    tablet: KioskBadge;
    hour: number;
    idle: string | null;
    /** «Documentos por firmar» of this screen, where the agreement is signed. */
    signUrl: string;
}) {
    const { view, busy } = tablet;
    const person = tablet.person();

    if (view.step === 'agreement') {
        return (
            <KioskAgreementStep
                agreement={view.agreement}
                idle={idle}
                signUrl={signUrl}
                onLater={tablet.greet}
            />
        );
    }

    if (view.step === 'marked') {
        return (
            <KioskMarked
                type={view.type}
                time={view.time}
                flag={view.flag}
                busy={busy}
                idle={idle}
                onWeek={() => tablet.week('previous')}
                onLeave={tablet.rest}
            />
        );
    }

    if (view.step === 'week') {
        const { week } = view;

        return (
            <KioskWeekStep
                week={week}
                refusal={view.refusal}
                reason={tablet.reason}
                busy={busy}
                idle={idle}
                onWhich={tablet.week}
                onReason={tablet.setReason}
                onConfirm={() => tablet.confirm(week.which, week.digest)}
                onDispute={() => tablet.dispute(week.which, week.digest)}
                onLeave={tablet.rest}
            />
        );
    }

    return view.step === 'greeting' && person !== null ? (
        <KioskGreeting
            person={person}
            hour={hour}
            refusal={view.refusal}
            busy={busy}
            idle={idle}
            onMark={tablet.mark}
            onWeek={() => tablet.week('previous')}
            onLeave={tablet.rest}
        />
    ) : null;
}
