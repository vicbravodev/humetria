import { CircleDashed } from 'lucide-react';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import type { TrackPoint } from '@/lib/attendance/day-track';
import { cn } from '@/lib/utils';

const STYLE: Record<TrackPoint['kind'], string> = {
    online: 'rounded-full border-2 border-card bg-foreground',
    offline: 'rounded-full border-2 border-foreground bg-card',
    correction: 'rotate-45 rounded-mark border-2 border-card bg-foreground',
    asked: 'flex size-5 items-center justify-center rounded-full bg-card text-primary',
};

/** One mark on a DayTrack row, by its shape: online solid, offline hollow, correction a diamond, requested dashed. */
export default function DayTrackMark({ mark }: { mark: TrackPoint }) {
    return (
        <Tooltip>
            <TooltipTrigger asChild>
                <span
                    tabIndex={0}
                    className={cn(
                        'absolute top-1/2 size-3 -translate-x-1/2 -translate-y-1/2 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring',
                        STYLE[mark.kind],
                    )}
                    style={{ left: `${mark.percent}%` }}
                >
                    {mark.kind === 'asked' && (
                        <CircleDashed aria-hidden className="size-5" />
                    )}
                </span>
            </TooltipTrigger>
            <TooltipContent>{mark.tip}</TooltipContent>
        </Tooltip>
    );
}
