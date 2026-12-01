import StartDateCard from '@/components/leave/start-date-card';
import TerminationCard from '@/components/leave/termination-card';
import type { LeaveRecordTermination, LeaveStartDateReview } from '@/types';

/** What waits on the record before its period: a corrected start date to confirm, the days owed to who left. */
export default function RecordNotices({
    name,
    review,
    termination,
}: {
    name: string;
    review: LeaveStartDateReview | null;
    termination: LeaveRecordTermination | null;
}) {
    return (
        <>
            {review !== null && <StartDateCard review={review} name={name} />}
            {termination !== null && (
                <TerminationCard termination={termination} />
            )}
        </>
    );
}
