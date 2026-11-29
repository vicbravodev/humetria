import { previewOf } from '@/lib/expenses/review';
import type { PortalExpenseLine } from '@/types';

const TAGS = { pdf: 'PDF', photo: 'FOTO' } as const;

/**
 * A receipt drawn small in its row (lienzo Revisión): a sheet with a few lines and what it is, never the file itself, so the
 * list loads nothing and nothing is downloaded until a receipt is opened.
 */
export default function ReviewThumb({
    receipts,
}: {
    receipts: PortalExpenseLine['receipts'];
}) {
    const kind = previewOf(receipts);
    const tag =
        kind === null ? (receipts.length === 0 ? '—' : 'XML') : TAGS[kind];

    return (
        <span
            aria-hidden
            className="relative flex h-[68px] w-14 shrink-0 flex-col gap-[5px] rounded-md border bg-card px-2 py-2.5"
        >
            <span className="h-1 w-3/5 rounded-mark bg-muted" />
            <span className="h-1 w-full rounded-mark bg-muted" />
            <span className="h-1 w-4/5 rounded-mark bg-muted" />
            <span className="absolute bottom-1 left-1 rounded-mark bg-secondary px-1 text-[9px] leading-3.5 font-semibold text-muted-foreground">
                {tag}
            </span>
        </span>
    );
}
