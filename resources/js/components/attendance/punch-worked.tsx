import type { DayMark, PunchToday } from '@/lib/attendance/punch';
import { duration } from '@/lib/attendance/week-text';

/**
 * «3 h 10 min trabajadas» (board 1): the minutes of the day so far, said only to the person of the session (the page sends them
 * to nobody else) and only once the day began.
 */
export default function PunchWorked({
    marks,
    today,
}: {
    marks: DayMark[] | null;
    today: PunchToday | null;
}) {
    const worked = today?.workedMinutes;

    if (worked === undefined || marks === null || marks.length === 0) {
        return null;
    }

    return (
        <p>
            <span className="text-kpi tabular-nums">{duration(worked)}</span>{' '}
            <span className="text-muted-foreground">trabajadas</span>
        </p>
    );
}
