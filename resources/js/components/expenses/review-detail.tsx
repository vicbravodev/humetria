import LineUndo from '@/components/expenses/line-undo';
import ReviewActions from '@/components/expenses/review-actions';
import ReviewChecks from '@/components/expenses/review-checks';
import ReviewFacts from '@/components/expenses/review-facts';
import ReviewNav from '@/components/expenses/review-nav';
import ReviewPreview from '@/components/expenses/review-preview';
import ReviewTaxes from '@/components/expenses/review-taxes';
import { previewOf, reviewChecks } from '@/lib/expenses/review';
import type { ExpenseRequestDetail, ReviewExpenseLine } from '@/types';

/**
 * The receipt open in the review (lienzo Revisión): which of how many it is, with the one before and after; its file; what
 * the automatic review says of it; what it is and its files to download; the taxes of its invoice; and, while it waits for
 * accounting, its answer; once decided, «Deshacer» while accounting can still undo it (C-29).
 */
export default function ReviewDetail({
    request,
    target,
    line,
    position,
    href,
    canReview,
    onSelect,
    onEnlarge,
}: {
    request: ExpenseRequestDetail;
    target: { tenant: string; expenseRequest: string; line: string };
    line: ReviewExpenseLine;
    position: {
        index: number;
        total: number;
        previous: string | null;
        next: string | null;
    };
    href: (
        kind: ReviewExpenseLine['receipts'][number],
        inline?: boolean,
    ) => string;
    canReview: boolean;
    onSelect: (id: string) => void;
    onEnlarge: () => void;
}) {
    const kind = previewOf(line.receipts);

    return (
        <aside
            aria-label="Comprobante abierto"
            className="flex flex-col overflow-hidden card @4xl:sticky @4xl:top-4"
        >
            <ReviewNav line={line} position={position} onSelect={onSelect} />
            <ReviewPreview
                kind={kind}
                href={kind === null ? null : href(kind, true)}
                label={`Comprobante de ${line.category}`}
                onEnlarge={onEnlarge}
            />
            <div className="flex flex-col gap-4 p-6">
                <ReviewChecks checks={reviewChecks(line, request)} />
                <ReviewFacts line={line} href={href} />
                {line.taxes !== null && <ReviewTaxes taxes={line.taxes} />}
                {canReview && line.status === 'pending' && (
                    <ReviewActions target={target} line={line} />
                )}
                {line.undo !== null && (
                    <LineUndo
                        request={request}
                        target={target}
                        line={line}
                        until={line.undo.until}
                    />
                )}
            </div>
        </aside>
    );
}
