import { cn } from '@/lib/utils';

const SIZES = {
    panel: 'text-sm',
    // The portal reads at 16 px (design-system.md, «Portal de la persona trabajadora»).
    portal: 'text-base',
};

/** Where a question flow goes (board V2-Politica): «Pregunta 1 de 8», about how long is left and the bar. */
export default function FlowProgress({
    label,
    left,
    value,
    max,
    size = 'panel',
}: {
    label: string;
    /** «Faltan unos 12 min», or nothing on the review. */
    left: string | null;
    value: number;
    max: number;
    size?: keyof typeof SIZES;
}) {
    const percent = max === 0 ? 0 : Math.min(100, (value / max) * 100);

    return (
        <div className="flex flex-col gap-2.5">
            <div className={cn('flex justify-between gap-3', SIZES[size])}>
                <span className="font-medium">{label}</span>
                {left !== null && (
                    <span className="text-muted-foreground">{left}</span>
                )}
            </div>
            <div
                role="progressbar"
                aria-label={label}
                aria-valuemin={0}
                aria-valuemax={max}
                aria-valuenow={Math.min(value, max)}
                className="h-1.5 w-full overflow-hidden rounded-full bg-track"
            >
                <div
                    className="h-full w-full rounded-full bg-primary transition-transform duration-slow ease-out motion-reduce:transition-none"
                    // The fill is the whole track slid back out of it: transform, not width, so the bar never reflows.
                    style={{ transform: `translateX(-${100 - percent}%)` }}
                />
            </div>
        </div>
    );
}
