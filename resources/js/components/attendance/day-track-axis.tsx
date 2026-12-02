import { trackTicks, type TrackWindow } from '@/lib/attendance/day-track';

/** The hours above a block of rows of DayTrack, every two, on the same window as them. */
export default function DayTrackAxis({ window }: { window: TrackWindow }) {
    return (
        <div
            aria-hidden
            className="relative h-5 w-full text-sm text-muted-foreground"
        >
            {trackTicks(window).map((tick) => (
                <span
                    key={tick.label}
                    className="absolute -translate-x-1/2 tabular-nums first:translate-x-0 last:-translate-x-full"
                    style={{ left: `${tick.percent}%` }}
                >
                    {tick.label}
                </span>
            ))}
        </div>
    );
}
