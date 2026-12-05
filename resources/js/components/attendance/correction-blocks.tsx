import { correctionBlocks } from '@/lib/attendance/correction-blocks';
import type { Verdict } from '@/lib/attendance/correction-day';
import { cn } from '@/lib/utils';
import type { CorrectionDetail } from '@/types';

/**
 * The three blocks that make a day understood without reading the marks: «El registro dice», «Pide» and «Si lo resuelves
 * así», which follows what is chosen; side by side where they fit.
 */
export default function CorrectionBlocks({
    detail,
    verdict,
}: {
    detail: CorrectionDetail;
    verdict: Verdict;
}) {
    return (
        <div className="grid gap-3 @lg:auto-cols-fr @lg:grid-flow-col">
            {correctionBlocks(detail, verdict).map((block) => (
                <div
                    key={block.title}
                    className={cn(
                        'flex flex-col gap-1 rounded-lg border bg-card p-4',
                        block.title === 'Pide' && 'border-primary',
                    )}
                >
                    <span className="text-caption text-muted-foreground">
                        {block.title}
                    </span>
                    <span className="text-h3 text-balance tabular-nums">
                        {block.value}
                    </span>
                    <span className="text-sm text-pretty text-muted-foreground">
                        {block.note}
                    </span>
                </div>
            ))}
        </div>
    );
}
