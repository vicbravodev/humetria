import { Head } from '@inertiajs/react';
import PortalTabBar from '@/components/humetria/portal-tab-bar';
import WeekScreen from '@/components/attendance/week-screen';
import { useWeek } from '@/hooks/use-week';
import type { RecordOffer } from '@/lib/attendance/my-record';
import type { PortalLinks } from '@/types';

/**
 * «Mi semana» (criterios 5.2, 5.4 and 8.1; board P4): with a session opened with their key, or after their device verifies
 * them, a person sees their marks and hours of one week, why RH corrected a mark, and confirms it or says what is not right; they ask RH to correct a mark or to add
 * one they forgot, and see where each request stands.
 */
export default function Week({
    company,
    slug,
    deliverUrl,
    start,
    week,
    optionsUrl,
    weekUrl,
    punchUrl,
    record,
    correctionOptionsUrl,
    correctionUrl,
    frame,
}: {
    company: string;
    /** The company's address segment and where the phone delivers the marks it made without a connection. */
    slug: string;
    deliverUrl: string;
    start: string | null;
    /** The week as the server sends it (read with weekView), when a session opened with the key brought it; else null. */
    week: unknown;
    optionsUrl: string;
    weekUrl: string;
    punchUrl: string;
    /** «Mi registro»: where the person downloads their record and the periods it offers. */
    record: RecordOffer;
    correctionOptionsUrl: string;
    correctionUrl: string;
    /** The portal's bar for a person this phone knows: its addresses, and what waits for the person of the session. */
    frame: { links: PortalLinks; pending?: number } | null;
}) {
    const state = useWeek({
        slug,
        deliverUrl,
        optionsUrl,
        weekUrl,
        start,
        initial: week,
        correctionOptionsUrl,
        correctionUrl,
    });

    return (
        <>
            <Head title="Mi semana" />
            <WeekScreen
                company={company}
                punchUrl={punchUrl}
                record={record}
                state={state}
                bar={
                    frame === null ? undefined : (
                        <PortalTabBar current="week" frame={frame} />
                    )
                }
            />
        </>
    );
}
