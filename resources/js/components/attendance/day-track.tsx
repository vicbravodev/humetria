import DayTrackMark from '@/components/attendance/day-track-mark';
import DayTrackSegment from '@/components/attendance/day-track-segment';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import {
    trackDay,
    trackTicks,
    type TrackDay,
    type TrackWindow,
} from '@/lib/attendance/day-track';
import { cn } from '@/lib/utils';

/**
 * La línea del día: one day as a row on an axis of hours shared with the rest of its block (design system, DayTrack). The
 * stretches worked are jade, the overtime the tail of the last one, the pause dotted, the stretch without an end hatched and
 * short; each mark has its shape (online solid, offline hollow, correction diamond, requested dashed). What each part says is
 * in a tooltip on hover and on focus, and the whole day in a sentence for a screen reader.
 */
export default function DayTrack({
    day,
    window,
    size = 'sm',
    label,
}: {
    day: TrackDay;
    window: TrackWindow;
    size?: 'sm' | 'md';
    /** «Lunes 2 de noviembre»: what the row is, for a screen reader. */
    label: string;
}) {
    const layout = trackDay(day, window);
    const tall = size === 'md';
    const barHeight = tall ? 16 : 12;

    return (
        <div
            role="group"
            aria-label={`${label}: ${layout.said}`}
            className={cn('relative w-full', tall ? 'h-28' : 'h-7')}
        >
            <div aria-hidden className="absolute inset-0">
                {trackTicks(window).map((tick) => (
                    <span
                        key={tick.label}
                        className={cn(
                            'absolute border-l border-input first:border-l-0',
                            // Tall, the hours of the marks sit above and below the bar: the lines stay out of their way.
                            tall ? 'inset-y-9' : 'inset-y-0',
                        )}
                        style={{ left: `${tick.percent}%` }}
                    />
                ))}
            </div>
            {layout.schedule !== null && (
                <Tooltip>
                    <TooltipTrigger asChild>
                        <span
                            tabIndex={0}
                            className="absolute top-1/2 w-3 -translate-x-1/2 -translate-y-1/2 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                            style={{
                                left: `${layout.schedule.percent}%`,
                                height: barHeight + 16,
                            }}
                        >
                            <span className="absolute inset-y-1 left-1/2 w-0.5 -translate-x-1/2 bg-muted-foreground" />
                        </span>
                    </TooltipTrigger>
                    <TooltipContent>{layout.schedule.tip}</TooltipContent>
                </Tooltip>
            )}
            {layout.segments.map((segment) => (
                <DayTrackSegment
                    key={`${segment.kind}-${segment.from}`}
                    segment={segment}
                    height={barHeight}
                />
            ))}
            {layout.marks.map((mark) => (
                <DayTrackMark key={`${mark.time}-${mark.label}`} mark={mark} />
            ))}
            {tall &&
                layout.marks.map((mark, index) => (
                    <span
                        key={`label-${mark.time}-${mark.label}`}
                        aria-hidden
                        className={cn(
                            'absolute -translate-x-1/2 text-center text-sm leading-4 tabular-nums',
                            index % 2 === 0 ? 'top-0' : 'bottom-0',
                        )}
                        style={{ left: `${mark.percent}%` }}
                    >
                        <strong className="block font-medium">
                            {mark.time}
                        </strong>
                        <span className="text-muted-foreground">
                            {mark.label}
                        </span>
                    </span>
                ))}
        </div>
    );
}
