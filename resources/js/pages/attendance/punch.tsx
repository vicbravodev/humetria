import { Head } from '@inertiajs/react';
import InstallGuide from '@/components/humetria/install-guide';
import PortalSectionList from '@/components/humetria/portal-section-list';
import PortalTabBar from '@/components/humetria/portal-tab-bar';
import PunchScreen from '@/components/attendance/punch-screen';
import type { PunchPortal } from '@/components/attendance/punch-ready';
import PushOffer from '@/components/worker-access/push-offer';
import { useOfflineAwarePunch } from '@/hooks/use-offline-aware-punch';
import { useServerNow } from '@/hooks/use-server-now';
import type { PunchMode, PunchToday, Signer } from '@/lib/attendance/punch';
import type { Agreement } from '@/lib/attendance/punch-agreement';
import { elsewhere } from '@/lib/worker-access/portal';
import type { PortalFrame, PortalLinks } from '@/types';

/**
 * The portal around Marcar: the bar for a person this phone knows, and for the person of the session what waits for them in
 * their tools, the offer of the notices and how to install the app.
 */
function portalOf(
    frame: PortalFrame | { links: PortalLinks } | null,
    slug: string,
    company: string,
): PunchPortal | undefined {
    if (frame === null) {
        return undefined;
    }

    return {
        bar: <PortalTabBar current="home" frame={frame} />,
        content: 'sections' in frame && (
            <>
                <PortalSectionList
                    sections={elsewhere(frame.sections, frame.links.homeUrl)}
                    label="Lo que le espera"
                />
                <PushOffer slug={slug} />
                <InstallGuide company={company} />
            </>
        ),
    };
}

/**
 * A person marks their working day from their linked device (no account), screen by screen: before marking, each test as
 * it passes, the mark taken, or what went wrong and what to do. When nobody is known in this browser, the person identifies
 * first. The clock is the server's, in the zone of the person's center. A mark refused can be asked of RH from here, and
 * the agreement, when it was not accepted, is accepted here with the mark. Marcar is the portal's Inicio: the bar for a person this
 * phone knows, and for the person of the session what waits for them in their tools, the offer of the notices and, last, how to
 * install the app (until it is installed).
 */
export default function Punch({
    company,
    slug,
    qr,
    person,
    center,
    today,
    identify,
    agreement,
    mode,
    scannedAt,
    qrTypes,
    now,
    optionsUrl,
    punchUrl,
    forgetUrl,
    ticketsUrl,
    deliverUrl,
    weekUrl,
    enterUrl,
    correctionOptionsUrl,
    correctionUrl,
    timezone,
    frame,
}: {
    company: string;
    /** The company's address segment: the phone keeps what it needs to mark without a connection under it. */
    slug: string;
    qr: string | null;
    person: Signer | null;
    /** The center of the person the page greets, beside the date; null for nobody. */
    center: string | null;
    today: PunchToday | null;
    /** The entrance with the key of today, for a phone that knows nobody: it identifies before anything else (spec 4). */
    identify: { optionsUrl: string; enterUrl: string } | null;
    /** The agreement the person of the session has not signed: read and signed before the steps. */
    agreement: Agreement | null;
    mode: PunchMode;
    scannedAt: string | null;
    /** The marks that ask for the code; null when nobody is known (the reader is offered). */
    qrTypes: string[] | null;
    /** The server's time when the page was made, in milliseconds. */
    now: number;
    optionsUrl: string;
    punchUrl: string;
    forgetUrl: string;
    /** Where the phone swaps a ticket for a new batch, and where it delivers the marks it made without a connection. */
    ticketsUrl: string;
    deliverUrl: string;
    weekUrl: string;
    /** The person's portal: where a person without a key here adds one, and where «Atrás» goes. */
    enterUrl: string;
    correctionOptionsUrl: string;
    correctionUrl: string;
    timezone: string;
    /** The portal's bar: with the person's tools for the person of the session, its addresses alone for a phone that only knows them. */
    frame: PortalFrame | { links: PortalLinks } | null;
}) {
    const punch = useOfflineAwarePunch({
        slug,
        ticketsUrl,
        deliverUrl,
        optionsUrl,
        punchUrl,
        forgetUrl,
        qr,
        initial: person,
        initialMarks: today?.marks,
        initialAgreement: agreement,
        mode,
    });
    const serverNow = useServerNow(now, 30_000);

    return (
        <>
            <Head title="Marcar asistencia" />
            <PunchScreen
                company={company}
                punch={punch}
                page={{
                    slug,
                    mode,
                    scannedAt,
                    qrTypes,
                    today,
                    center,
                    identify,
                    weekUrl,
                    enterUrl,
                    correctionOptionsUrl,
                    correctionUrl,
                    timezone,
                }}
                now={serverNow}
                portal={portalOf(frame, slug, company)}
            />
        </>
    );
}
