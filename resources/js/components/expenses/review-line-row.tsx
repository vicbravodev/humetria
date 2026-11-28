import ReviewAmount from '@/components/expenses/review-amount';
import ReviewStatus from '@/components/expenses/review-status';
import ReviewThumb from '@/components/expenses/review-thumb';
import { Badge } from '@/components/ui/badge';
import { receiptsText } from '@/lib/expenses/review';
import { satLabel, satTone } from '@/lib/expenses/sat';
import { cn } from '@/lib/utils';
import type { ReviewExpenseLine } from '@/types';

/**
 * One receipt in the list of the review (lienzo Revisión), a row to pick: its drawing, its category with what stands out
 * (what the SAT said, without invoice, above the policy), who issued it or what it was and its files; its amount and what
 * accounting said of it. The one open is marked.
 */
export default function ReviewLineRow({
    line,
    selected,
    onSelect,
}: {
    line: ReviewExpenseLine;
    selected: boolean;
    onSelect: () => void;
}) {
    const what = line.invoice?.issuer ?? line.description;

    return (
        <button
            type="button"
            aria-current={selected ? 'true' : undefined}
            onClick={onSelect}
            className={cn(
                'grid w-full grid-cols-[56px_minmax(0,1fr)] items-center gap-x-4 gap-y-2 card px-4 py-3.5 text-left transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring @md:grid-cols-[56px_minmax(0,1fr)_auto]',
                selected
                    ? 'border-primary bg-accent ring-1 ring-primary'
                    : 'hover:bg-muted/50',
            )}
        >
            <ReviewThumb receipts={line.receipts} />
            <span className="flex min-w-0 flex-col gap-1">
                <span className="flex flex-wrap items-center gap-2">
                    <span className="font-semibold">{line.category}</span>
                    {line.sat !== null && (
                        <Badge variant={satTone(line.sat)}>
                            {satLabel(line.sat)}
                        </Badge>
                    )}
                    {!line.deductible && (
                        <Badge variant="outline">Sin factura</Badge>
                    )}
                    {line.exceedsPolicy && (
                        <Badge variant="warning">Excede la política</Badge>
                    )}
                </span>
                <span className="truncate text-meta text-muted-foreground">
                    {[what, receiptsText(line.receipts)]
                        .filter((part) => part !== null && part !== '')
                        .join(' · ')}
                </span>
            </span>
            <span className="col-start-2 flex flex-wrap items-center justify-between gap-2 @md:col-start-3 @md:flex-col @md:items-end">
                <ReviewAmount amount={line.amount} />
                <ReviewStatus line={line} />
            </span>
        </button>
    );
}
