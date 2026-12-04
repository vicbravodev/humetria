import { useElementWidth } from '@/hooks/use-element-width';
import type { TrackPoint } from '@/lib/attendance/day-track';
import { dayLabels } from '@/lib/attendance/day-track-labels';
import { cn } from '@/lib/utils';

/** The hours and names of the marks of a tall row of DayTrack, only where they fit at the row's width (dayLabels). */
export default function DayTrackLabels({
    marks,
}: {
    marks: readonly TrackPoint[];
}) {
    const { ref, width } = useElementWidth<HTMLDivElement>();

    return (
        <div
            ref={ref}
            aria-hidden
            className="pointer-events-none absolute inset-0"
        >
            {dayLabels(marks, width).map((label) => (
                <span
                    key={`${label.time}-${label.label}`}
                    className={cn(
                        'absolute text-center text-sm leading-4 whitespace-nowrap tabular-nums',
                        label.lane === 0 ? 'top-0' : 'bottom-0',
                    )}
                    style={{ left: label.left, width: label.width }}
                >
                    <strong className="block font-medium">{label.time}</strong>
                    <span className="text-muted-foreground">{label.label}</span>
                </span>
            ))}
        </div>
    );
}
