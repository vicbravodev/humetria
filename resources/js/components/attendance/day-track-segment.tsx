import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import type { TrackSegment } from '@/lib/attendance/day-track';
import { cn } from '@/lib/utils';

const STYLE: Record<TrackSegment['kind'], string> = {
    worked: 'bg-primary',
    overtime: 'bg-risk-medio',
    pause: 'h-0 border-t-2 border-dotted border-muted-foreground',
    open: 'bg-[repeating-linear-gradient(135deg,var(--muted-foreground)_0,var(--muted-foreground)_2px,var(--muted)_2px,var(--muted)_6px)]',
    asked: 'border-2 border-dashed border-primary',
};

/** The open stretch has no end (or no start): it is drawn this wide, never reaching an hour. */
const OPEN_WIDTH = 48;

/** One stretch of a DayTrack row: worked, overtime, pause, open or requested, with what it is on hover and on focus. */
export default function DayTrackSegment({
    segment,
    height,
}: {
    segment: TrackSegment;
    height: number;
}) {
    return (
        <Tooltip>
            <TooltipTrigger asChild>
                <span
                    tabIndex={0}
                    className={cn(
                        'absolute top-1/2 -translate-y-1/2 rounded-mark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring',
                        STYLE[segment.kind],
                        segment.serious && 'bg-risk-muy-alto',
                    )}
                    style={{
                        // An open stretch with no start ends at its mark: it is drawn before it.
                        left: segment.before
                            ? `calc(${segment.left}% - ${OPEN_WIDTH}px)`
                            : `${segment.left}%`,
                        width:
                            segment.to === null
                                ? OPEN_WIDTH
                                : `${segment.width}%`,
                        height: segment.kind === 'pause' ? undefined : height,
                    }}
                />
            </TooltipTrigger>
            <TooltipContent>{segment.tip}</TooltipContent>
        </Tooltip>
    );
}
