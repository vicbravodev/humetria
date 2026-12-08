import DayStatusCard from '@/components/attendance/day-status-card';
import PunchButton from '@/components/attendance/punch-button';
import PunchHint from '@/components/attendance/punch-hint';
import PunchWorked from '@/components/attendance/punch-worked';
import { Button } from '@/components/ui/button';
import type { ReturnReasonForm } from '@/hooks/use-return-reason';
import type { MarkType } from '@/lib/attendance/next-step';
import type {
    DayMark,
    PunchMode,
    PunchToday,
    Signer,
} from '@/lib/attendance/punch';
import { dayStatus, nextAsksQr } from '@/lib/attendance/punch-view';

const AGREEMENT = {
    kind: 'agreement',
    title: 'Falta firmar su acuerdo',
    text: 'Sin la firma no se puede marcar',
} as const;

/**
 * The card of the day on Marcar (boards 1, 2 and 4): where the day stands, the hours worked (only to the person of the session),
 * the steps and how this person marks, in one line. An agreement to sign takes the place of the steps until it is signed.
 */
export default function PunchDayCard({
    person,
    today,
    marks,
    page,
    readInApp,
    returning,
    onReadAgreement,
    onMark,
}: {
    person: Signer;
    today: PunchToday | null;
    marks: DayMark[] | null;
    page: {
        mode: PunchMode;
        scannedAt: string | null;
        qrTypes: string[] | null;
        weekUrl: string;
    };
    readInApp: boolean;
    returning: ReturnReasonForm;
    /** Opens the agreement to read and sign; null when there is none to sign. */
    onReadAgreement: (() => void) | null;
    onMark: (type: MarkType) => void;
}) {
    if (onReadAgreement !== null) {
        return (
            <DayStatusCard status={AGREEMENT}>
                <Button
                    className="h-14 w-full text-lead font-semibold"
                    onClick={onReadAgreement}
                >
                    Leer y firmar mi acuerdo
                </Button>
            </DayStatusCard>
        );
    }

    return (
        <DayStatusCard
            status={dayStatus(person.next, marks, {
                returning: today?.returning ?? false,
                schedule: today?.schedule ?? null,
            })}
        >
            <PunchWorked marks={marks} today={today} />
            <PunchButton
                person={person}
                today={today}
                weekUrl={page.weekUrl}
                returning={returning}
                onMark={onMark}
            />
            <PunchHint
                mode={page.mode}
                scannedAt={page.scannedAt}
                readInApp={readInApp}
                qr={nextAsksQr(page.qrTypes, person.next)}
            />
        </DayStatusCard>
    );
}
