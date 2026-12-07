import { Head } from '@inertiajs/react';
import WeekScreen from '@/components/attendance/week-screen';
import { useWeek } from '@/hooks/use-week';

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
    correctionOptionsUrl,
    correctionUrl,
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
    correctionOptionsUrl: string;
    correctionUrl: string;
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
            <WeekScreen company={company} punchUrl={punchUrl} state={state} />
        </>
    );
}
