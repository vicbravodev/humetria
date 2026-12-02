import { useElementWidth } from '@/hooks/use-element-width';
import { axisLabels } from '@/lib/attendance/day-track-axis';
import type { TrackWindow } from '@/lib/attendance/day-track';
import { cn } from '@/lib/utils';

const ALIGN = {
    start: '',
    center: '-translate-x-1/2',
    end: '-translate-x-full',
};

/** The hours above a block of rows of DayTrack, on the same window as them: every two, or fewer as the column narrows, never touching. */
export default function DayTrackAxis({ window }: { window: TrackWindow }) {
    const { ref, width } = useElementWidth<HTMLDivElement>();

    return (
        <div
            ref={ref}
            aria-hidden
            className="relative h-5 w-full text-sm text-muted-foreground"
        >
            {axisLabels(window, width).map((tick) => (
                <span
                    key={tick.label}
                    className={cn(
                        'absolute whitespace-nowrap tabular-nums',
                        ALIGN[tick.align],
                    )}
                    style={{ left: `${tick.percent}%` }}
                >
                    {tick.label}
                </span>
            ))}
        </div>
    );
}
