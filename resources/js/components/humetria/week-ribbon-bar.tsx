import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import type { RibbonBar } from '@/lib/attendance/week-ribbon';
import { cn } from '@/lib/utils';

/** One day of the week ribbon: its bar, its initial when asked, and what it says on hover and on focus when it has a tip. */
export default function WeekRibbonBar({
    bar,
    away,
    size,
    initial,
    tip,
}: {
    bar: RibbonBar;
    away: boolean;
    size: 'sm' | 'md';
    initial: string | undefined;
    tip: string | undefined;
}) {
    const column = (
        <div
            className={cn(
                'flex flex-col items-center gap-1',
                tip !== undefined &&
                    'rounded-mark focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring',
            )}
            {...(tip === undefined
                ? {}
                : { role: 'img', 'aria-label': tip, tabIndex: 0 })}
        >
            <div
                className={cn(
                    'flex flex-col justify-end overflow-hidden rounded-mark',
                    away
                        ? 'border border-dashed border-muted-foreground'
                        : 'bg-track',
                    size === 'sm' ? 'h-[34px] w-[11px]' : 'h-14 w-4',
                )}
            >
                <span
                    className={cn(
                        'block w-full',
                        bar.over ? 'bg-risk-muy-alto' : 'bg-risk-medio',
                    )}
                    style={{ height: `${bar.overtime}%` }}
                />
                <span
                    className="block w-full bg-primary"
                    style={{ height: `${bar.ordinary}%` }}
                />
            </div>
            {initial !== undefined && (
                <span
                    aria-hidden
                    className="w-4 text-center text-caption text-muted-foreground"
                >
                    {initial}
                </span>
            )}
        </div>
    );

    if (tip === undefined) {
        return column;
    }

    return (
        <Tooltip>
            <TooltipTrigger asChild>{column}</TooltipTrigger>
            <TooltipContent>{tip}</TooltipContent>
        </Tooltip>
    );
}
