import { cn } from '@/lib/utils';

/**
 * Progress against a target (design system: Progress). The fill is primary until the target is met, then chart-3, to
 * show it closed without a traffic-light green. Always next to a written count: the bar alone is not enough.
 */
export default function ProgressBar({
    value,
    max,
    label,
}: {
    value: number;
    max: number;
    label: string;
}) {
    const complete = max > 0 && value >= max;
    const percent = max === 0 ? 0 : Math.min(100, (value / max) * 100);

    return (
        <div
            role="progressbar"
            aria-label={label}
            aria-valuemin={0}
            aria-valuemax={max}
            aria-valuenow={Math.min(value, max)}
            className="h-2 w-full overflow-hidden rounded-full bg-muted"
        >
            <div
                className={cn(
                    'h-full w-full rounded-full transition-transform duration-slow ease-out motion-reduce:transition-none',
                    complete ? 'bg-chart-3' : 'bg-primary',
                )}
                // The fill is the whole track slid back out of it: transform, not width, so the bar never reflows.
                style={{ transform: `translateX(-${100 - percent}%)` }}
            />
        </div>
    );
}
