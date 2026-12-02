import { trackTicks, type TrackWindow } from '@/lib/attendance/day-track';
import { cn } from '@/lib/utils';

/** The hours above a block of rows of DayTrack, every two (every four in a narrow container), on the same window as them. */
export default function DayTrackAxis({ window }: { window: TrackWindow }) {
    return (
        <div
            aria-hidden
            className="relative h-5 w-full text-sm text-muted-foreground"
        >
            {trackTicks(window).map((tick, index) => (
                <span
                    key={tick.label}
                    className={cn(
                        'absolute -translate-x-1/2 tabular-nums first:translate-x-0 last:-translate-x-full',
                        // In a narrow container (a phone) the hours every two would touch: every four, there.
                        index % 2 === 1 && '@max-lg:invisible',
                    )}
                    style={{ left: `${tick.percent}%` }}
                >
                    {tick.label}
                </span>
            ))}
        </div>
    );
}
