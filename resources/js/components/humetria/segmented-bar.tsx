import { segmentTone } from '@/lib/chart';
import { cn } from '@/lib/utils';

/**
 * A whole split in its parts (Resumen de Gastos: what was proven by category): one bar, each part as long as its share and
 * in the color of its place (or its own `tone`), a hairline apart; its legend, in the same colors, says the figures.
 */
export default function SegmentedBar({
    label,
    segments,
}: {
    label: string;
    segments: { key: string; label: string; percent: string; tone?: string }[];
}) {
    return (
        <div
            role="img"
            aria-label={label}
            className="flex h-5 gap-0.5 overflow-hidden rounded-md"
        >
            {segments.map((segment, index) => (
                <div
                    key={segment.key}
                    title={`${segment.label} ${segment.percent} %`}
                    className={cn(
                        'min-w-0 basis-0 [-webkit-print-color-adjust:exact] [print-color-adjust:exact]',
                        segment.tone ?? segmentTone(index),
                    )}
                    style={{ flexGrow: Number(segment.percent) }}
                />
            ))}
        </div>
    );
}
