import type { ReactNode } from 'react';
import LocationNote from '@/components/attendance/location-note';
import PunchDayCard from '@/components/attendance/punch-day-card';
import PunchFeedback from '@/components/attendance/punch-feedback';
import PunchGreeting from '@/components/attendance/punch-greeting';
import PunchReturnForm from '@/components/attendance/punch-return-form';
import PunchScanFirst from '@/components/attendance/punch-scan-first';
import WorkerFrame from '@/components/worker-frame';
import type { ReturnReasonForm } from '@/hooks/use-return-reason';
import { useScanFirst } from '@/hooks/use-scan-first';
import { clockNow } from '@/lib/attendance/correction';
import type { MarkType } from '@/lib/attendance/next-step';
import type {
    DayMark,
    PunchMode,
    PunchToday,
    Signer,
} from '@/lib/attendance/punch';
import type { PunchFeedback as Feedback } from '@/lib/attendance/punch-state';

/** The portal's bar at the foot of Marcar, and what the page adds under the day (its tools, the notices). */
export type PunchPortal = { bar: ReactNode; content: ReactNode };

/** With the portal's bar Marcar is the Inicio, with nothing to go back to; without it, «Atrás» goes back to the portal. */
function framing(
    portal: PunchPortal | undefined,
    enterUrl: string,
): { back: string } | { bar: ReactNode } {
    return portal === undefined ? { back: enterUrl } : { bar: portal.bar };
}

/**
 * Before marking, and between marks (boards 1, 2 and 4): who the screen speaks to, and one card with where their day stands, the
 * hours worked (only to the person of the session) and the steps; then what waits in their tools and why the position is asked
 * (not to a remote person: theirs is dropped). An agreement to sign takes the place of the steps until it is signed. The return's
 * form is a screen of its own.
 */
export default function PunchReady({
    company,
    person,
    center,
    today: day,
    marks,
    feedback,
    page,
    now,
    readInApp,
    notes,
    portal,
    returning,
    onReadAgreement,
    onMark,
    onCode,
    onForget,
}: {
    company: string;
    person: Signer;
    center: string | null;
    today: PunchToday | null;
    marks: DayMark[] | null;
    feedback: Feedback | null;
    page: {
        mode: PunchMode;
        scannedAt: string | null;
        /** The marks that ask for the code (the policy's); null when nobody is known. */
        qrTypes: string[] | null;
        weekUrl: string;
        enterUrl: string;
        timezone: string;
    };
    /** The server's time now: the date and the greeting are the center's at that moment, never the phone's. */
    now: number;
    /** The code was read with the app's camera. */
    readInApp: boolean;
    /** What the screen says of the marks made without a connection: the queue, the ones not accepted, the readiness. */
    notes?: ReactNode;
    portal?: PunchPortal | undefined;
    /** The form of «Regresé a trabajar». */
    returning: ReturnReasonForm;
    /** Opens the agreement to read and sign; null when there is none to sign. */
    onReadAgreement: (() => void) | null;
    /** `scanned` is the code the camera just read for this mark. */
    onMark: (type: MarkType, scanned?: string) => void;
    /** The camera read the code of the screen of the person's center. */
    onCode: (code: string) => void;
    onForget: () => void;
}) {
    const today = clockNow(new Date(now), page.timezone);
    const scan = useScanFirst({
        qrTypes: page.qrTypes,
        scannedAt: page.scannedAt,
        readInApp,
        onMark,
        onCode,
    });

    if (returning.open) {
        return (
            <PunchReturnForm
                company={company}
                endedAt={
                    marks?.findLast((mark) => mark.type === 'end')?.time ?? null
                }
                form={returning}
                onSend={() => scan.start('start', true)}
            />
        );
    }

    return (
        <WorkerFrame company={company} {...framing(portal, page.enterUrl)}>
            <div className="flex w-full max-w-md flex-col gap-4">
                <PunchGreeting
                    person={person}
                    center={center}
                    today={today}
                    onForget={onForget}
                />
                {onReadAgreement === null && (
                    <PunchFeedback feedback={feedback} />
                )}
                <PunchDayCard
                    person={person}
                    today={day}
                    marks={marks}
                    page={page}
                    readInApp={readInApp}
                    returning={returning}
                    onReadAgreement={onReadAgreement}
                    onMark={scan.start}
                />
                {notes}
                {portal?.content}
                {page.mode !== 'remote' && <LocationNote />}
            </div>
            {scan.scanning !== null && scan.slug !== null && (
                <PunchScanFirst
                    type={scan.scanning}
                    slug={scan.slug}
                    onRead={scan.read}
                    onClose={scan.close}
                />
            )}
        </WorkerFrame>
    );
}
