import { useState } from 'react';
import PunchAgreement from '@/components/attendance/punch-agreement';
import PunchCannotMark from '@/components/attendance/punch-cannot-mark';
import PunchIdentify from '@/components/attendance/punch-identify';
import PunchOfflineNotes from '@/components/attendance/punch-offline-notes';
import PunchReady from '@/components/attendance/punch-ready';
import type { PunchPortal } from '@/components/attendance/punch-ready';
import type { useOfflineAwarePunch } from '@/hooks/use-offline-aware-punch';
import type { PunchMode, PunchToday } from '@/lib/attendance/punch';
import { feedbackAgreement } from '@/lib/attendance/punch-state';
import { hello } from '@/lib/attendance/punch-view';

/**
 * The screen before marking, and between marks, with what is said of the marks made without a connection: the queue, the ones
 * the server did not accept and the way to ask whether this phone is ready. An agreement to sign is a card in place of the steps,
 * which opens it to read and sign; «Ahora no» goes back to the card. A phone that knows nobody only identifies (spec 4); the person of the session it cannot greet is told they cannot mark yet.
 */
export default function PunchScreenReady({
    company,
    punch,
    page,
    now,
    portal,
}: {
    company: string;
    punch: ReturnType<typeof useOfflineAwarePunch>;
    page: {
        slug: string;
        mode: PunchMode;
        scannedAt: string | null;
        qrTypes: string[] | null;
        today: PunchToday | null;
        center: string | null;
        /** The entrance with the key, for a phone that knows nobody; null when it knows the person. */
        identify: { optionsUrl: string; enterUrl: string } | null;
        weekUrl: string;
        enterUrl: string;
        correctionOptionsUrl: string;
        correctionUrl: string;
        timezone: string;
    };
    /** The server's time now. */
    now: number;
    portal?: PunchPortal | undefined;
}) {
    const agreement = feedbackAgreement(punch.feedback);
    // The agreement shows as a card in place of the steps (board 4): «Leer y firmar mi acuerdo» opens it, «Ahora no» goes back to it.
    const [reading, setReading] = useState(false);

    if (punch.person === null) {
        return page.identify === null ? (
            <PunchCannotMark company={company} portal={portal} />
        ) : (
            <PunchIdentify
                company={company}
                identify={page.identify}
                enterUrl={page.enterUrl}
            />
        );
    }

    if (agreement !== null && reading) {
        return (
            <PunchAgreement
                company={company}
                slug={page.slug}
                agreement={agreement}
                hello={hello(punch.person, now, page.timezone)}
                name={punch.person.name}
                portal={portal}
                on={{
                    forget: punch.forget,
                    signed: punch.agreementSigned,
                    outdated: punch.agreementOutdated,
                    forgotten: punch.agreementForgotten,
                    later: () => setReading(false),
                }}
            />
        );
    }

    return (
        <PunchReady
            company={company}
            person={punch.person}
            center={page.center}
            today={page.today}
            marks={punch.marks}
            feedback={punch.feedback}
            page={page}
            now={now}
            readInApp={punch.readInApp}
            portal={portal}
            returning={punch.returning}
            onReadAgreement={agreement === null ? null : () => setReading(true)}
            notes={
                <PunchOfflineNotes
                    flow={punch.offline}
                    correction={{
                        optionsUrl: page.correctionOptionsUrl,
                        url: page.correctionUrl,
                    }}
                />
            }
            onMark={punch.mark}
            onCode={punch.readCode}
            onForget={punch.forget}
        />
    );
}
