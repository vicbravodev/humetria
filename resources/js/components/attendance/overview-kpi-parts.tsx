import SegmentedBar from '@/components/humetria/segmented-bar';
import type { KpiPart } from '@/lib/attendance/overview-kpis';
import { cn } from '@/lib/utils';

/** A figure split in its parts: the bar, which says them to a screen reader, and its legend in the same colors. */
export default function OverviewKpiParts({ parts }: { parts: KpiPart[] }) {
    if (parts.length === 0) {
        return null;
    }

    return (
        <div className="flex flex-col gap-2 pt-1">
            <SegmentedBar
                label={parts.map((part) => part.label).join(', ')}
                segments={parts}
            />
            <ul className="ph-mask flex flex-wrap gap-x-4 gap-y-1.5 text-caption text-muted-foreground">
                {parts.map((part) => (
                    <li key={part.key} className="flex items-center gap-1.5">
                        <i
                            aria-hidden
                            className={cn('size-2.5 rounded-mark', part.tone)}
                        />
                        {part.label}
                    </li>
                ))}
            </ul>
        </div>
    );
}
