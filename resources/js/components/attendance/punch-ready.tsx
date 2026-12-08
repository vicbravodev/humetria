import type { ReactNode } from 'react';
import DayMarks from '@/components/attendance/day-marks';
import LinkDeviceNote from '@/components/attendance/link-device-note';
import LocationNote from '@/components/attendance/location-note';
import WorkerFrame from '@/components/worker-frame';
import PunchButton from '@/components/attendance/punch-button';
import PunchFeedback from '@/components/attendance/punch-feedback';
import PunchGreeting from '@/components/attendance/punch-greeting';
import PunchHint from '@/components/attendance/punch-hint';
import PunchScanFirst from '@/components/attendance/punch-scan-first';
import PunchWeekLink from '@/components/attendance/punch-week-link';
import { clockNow } from '@/lib/attendance/correction';
import type { MarkType } from '@/lib/attendance/next-step';
import type {
    DayMark,
    PunchMode,
    PunchToday,
    Signer,
} from '@/lib/attendance/punch';
import type { PunchFeedback as Feedback } from '@/lib/attendance/punch-state';
import { nextAsksQr, TIME_RECORD } from '@/lib/attendance/punch-view';
import type { ReturnReasonForm } from '@/hooks/use-return-reason';
import { useScanFirst } from '@/hooks/use-scan-first';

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
 * Before marking, and between marks (board «Asistencia: marcar, acciones en 2×2»): the content first and the steps compact
 * at the foot. Who the screen speaks to and where their day stands, «Mi semana» where it is seen, why the position is asked
 * (not to a remote person: theirs is dropped) and how to get a key, to open. With the portal's bar Marcar is the Inicio; without it,
 * «Atrás» goes back to the portal.
 */
export default function PunchReady({
    company,
    person,
    today: day,
    marks,
    feedback,
    mode,
    scannedAt,
    qrTypes,
    weekUrl,
    enterUrl,
    timezone,
    now,
    readInApp,
    notes,
    portal,
    returning,
    onMark,
    onCode,
    onForget,
}: {
    company: string;
    person: Signer | null;
    today: PunchToday | null;
    marks: DayMark[] | null;
    feedback: Feedback | null;
    mode: PunchMode;
    scannedAt: string | null;
    /** The marks that ask for the code (the policy's); null when nobody is known. */
    qrTypes: string[] | null;
    weekUrl: string;
    enterUrl: string;
    timezone: string;
    /** The server's time now: the date and the greeting are the center's at that moment, never the phone's. */
    now: number;
    /** The code was read with the app's camera. */
    readInApp: boolean;
    /** What the screen says of the marks made without a connection: the queue, the ones not accepted, the readiness. */
    notes?: ReactNode;
    portal?: PunchPortal | undefined;
    /** The form of «Regresé a trabajar». */
    returning: ReturnReasonForm;
    /** `scanned` is the code the camera just read for this mark. */
    onMark: (type: MarkType, scanned?: string) => void;
    /** The camera read the code of the screen of the person's center. */
    onCode: (code: string) => void;
    onForget: () => void;
}) {
    const today = clockNow(new Date(now), timezone);
    const scan = useScanFirst({
        qrTypes,
        hasCode: readInApp || scannedAt !== null,
        onMark,
        onCode,
    });

    return (
        <WorkerFrame
            company={company}
            area={TIME_RECORD}
            {...framing(portal, enterUrl)}
            actions={
                <>
                    <PunchButton
                        person={person}
                        today={day}
                        weekUrl={weekUrl}
                        returning={returning}
                        onMark={scan.start}
                    />
                    <PunchHint
                        mode={mode}
                        scannedAt={scannedAt}
                        readInApp={readInApp}
                        qr={nextAsksQr(qrTypes, person?.next ?? null)}
                    />
                </>
            }
        >
            <div className="flex w-full max-w-md flex-col gap-4">
                <PunchGreeting
                    person={person}
                    marks={marks}
                    day={day}
                    today={today}
                    onForget={onForget}
                />
                <PunchFeedback feedback={feedback} />
                {notes}
                <PunchWeekLink href={weekUrl} />
                {marks !== null && <DayMarks marks={marks} />}
                {mode !== 'remote' && <LocationNote />}
                {person === null && <LinkDeviceNote enterUrl={enterUrl} />}
                {portal?.content}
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
