import { clockNow } from '@/lib/attendance/correction';
import { dayTitle } from '@/lib/attendance/week-text';

/**
 * The clock of a work center's tablet on the wall (boards P5 and «Tableta»), read from across the room: the center's time, and
 * under it the day with its zone named. It keeps to the right, also when it wraps under the center's name on a narrow screen.
 */
export default function WallClock({
    now,
    timezone,
    timezoneLabel,
}: {
    now: number;
    timezone: string;
    timezoneLabel: string;
}) {
    const { date, time } = clockNow(new Date(now), timezone);

    return (
        <div className="ml-auto flex flex-col items-end text-right">
            <p className="text-4xl font-semibold tabular-nums">{time}</p>
            <p className="text-lg text-muted-foreground">
                {dayTitle(date)} · {timezoneLabel}
            </p>
        </div>
    );
}
