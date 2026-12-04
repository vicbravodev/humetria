import { correctionBlocks } from '@/lib/attendance/correction-blocks';
import { cn } from '@/lib/utils';
import type { CorrectionDetail } from '@/types';

/**
 * The three blocks that make a request understood without reading the line: «El registro dice», «Pide» (with the person's
 * reason in their words, which only whoever resolves receives) and «Si la apruebas»; side by side where they fit.
 */
export default function CorrectionBlocks({
    detail,
}: {
    detail: CorrectionDetail;
}) {
    const { record, asks, approve } = correctionBlocks(detail);
    const blocks = [
        { title: 'El registro dice', value: record.value, note: record.note },
        {
            title: 'Pide',
            value: asks.value,
            note: asks.quote === null ? null : `“${asks.quote}”`,
            asked: true,
        },
        ...(approve === null ? [] : [{ title: 'Si la apruebas', ...approve }]),
    ];

    return (
        <div className="grid gap-3 @lg:auto-cols-fr @lg:grid-flow-col">
            {blocks.map((block) => (
                <div
                    key={block.title}
                    className={cn(
                        'flex flex-col gap-1 rounded-lg border bg-card p-4',
                        'asked' in block && 'border-primary',
                    )}
                >
                    <span className="text-caption text-muted-foreground">
                        {block.title}
                    </span>
                    <span className="text-h3 tabular-nums">{block.value}</span>
                    {block.note !== null && (
                        <span className="text-sm text-pretty text-muted-foreground">
                            {block.note}
                        </span>
                    )}
                </div>
            ))}
        </div>
    );
}
