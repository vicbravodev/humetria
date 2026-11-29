import { cn } from '@/lib/utils';

/**
 * Progress against a target (design system: Progress). The fill is primary until the target is met, then chart-3, to
 * show it closed without a traffic-light green; `urgent` turns it terracotta (risk-alto) while time runs out, even when
 * the bar is full: a deadline that passed is urgent, not closed (design-system.md, «Los tonos risk-* fuera de la
 * escala»). Always next to a written count: the bar alone is not enough. Without `label` it is decorative, hidden from
 * screen readers, because the text beside it already says the same.
 */
export default function ProgressBar({
    value,
    max,
    label,
    urgent = false,
    className,
}: {
    value: number;
    max: number;
    label?: string;
    urgent?: boolean;
    /** Places the bar (its width, its margin). */
    className?: string;
}) {
    const complete = max > 0 && value >= max;
    const percent = max === 0 ? 0 : Math.min(100, (value / max) * 100);
    const read =
        label === undefined
            ? { 'aria-hidden': true }
            : {
                  role: 'progressbar',
                  'aria-label': label,
                  'aria-valuemin': 0,
                  'aria-valuemax': max,
                  'aria-valuenow': Math.min(value, max),
              };

    return (
        <div
            {...read}
            data-slot="progress-bar"
            className={cn(
                'h-2 w-full overflow-hidden rounded-full bg-muted',
                className,
            )}
        >
            <div
                className={cn(
                    'h-full w-full rounded-full transition-transform duration-slow ease-out motion-reduce:transition-none',
                    urgent && 'bg-risk-alto',
                    !urgent && (complete ? 'bg-chart-3' : 'bg-primary'),
                )}
                // The fill is the whole track slid back out of it: transform, not width, so the bar never reflows.
                style={{ transform: `translateX(-${100 - percent}%)` }}
            />
        </div>
    );
}
