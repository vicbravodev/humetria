import { useState } from 'react';
import ReviewBalance from '@/components/expenses/review-balance';
import ReviewDetail from '@/components/expenses/review-detail';
import ReviewLines from '@/components/expenses/review-lines';
import ReviewViewer from '@/components/expenses/review-viewer';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { neighbors } from '@/lib/expenses/review';
import { file } from '@/routes/tenant/expenses/lines';
import type {
    ExpenseBalance,
    ExpenseRequestDetail,
    ReviewExpenseLine,
} from '@/types';

/**
 * The review of what was spent (lienzo Revisión): at the left the balance and the receipts, each a row to open; at the right
 * the one open, with the one before and after it without leaving the page, and its viewer at full size. One column where
 * two do not fit. It opens on the first receipt still to review; an answer keeps the same one open.
 */
export default function ReviewWorkspace({
    request,
    lines,
    balance,
    canReview,
}: {
    request: ExpenseRequestDetail;
    lines: ReviewExpenseLine[];
    balance: ExpenseBalance;
    canReview: boolean;
}) {
    const tenant = useTenantSlug();
    const [selectedId, setSelectedId] = useState(
        () =>
            (lines.find((line) => line.status === 'pending') ?? lines[0])?.id ??
            null,
    );
    const [enlarged, setEnlarged] = useState(false);
    const line =
        lines.find((candidate) => candidate.id === selectedId) ?? lines[0];

    if (line === undefined) {
        return null;
    }

    const place = neighbors(lines, line.id);
    const position = { ...place, total: lines.length };
    const target = { tenant, expenseRequest: request.id, line: line.id };
    const href = (
        kind: ReviewExpenseLine['receipts'][number],
        inline = false,
    ) =>
        file.url(
            { ...target, kind },
            inline ? { query: { inline: 1 } } : undefined,
        );

    return (
        <div className="@container">
            <div className="grid items-start gap-6 @4xl:grid-cols-[minmax(0,1fr)_minmax(0,440px)]">
                <div className="flex min-w-0 flex-col gap-4">
                    <ReviewBalance
                        balance={balance}
                        advance={request.kind === 'advance'}
                    />
                    <ReviewLines
                        lines={lines}
                        selectedId={line.id}
                        onSelect={setSelectedId}
                    />
                </div>
                <ReviewDetail
                    request={request}
                    target={target}
                    line={line}
                    position={position}
                    href={href}
                    canReview={canReview}
                    onSelect={setSelectedId}
                    onEnlarge={() => setEnlarged(true)}
                />
            </div>
            <ReviewViewer
                key={line.id}
                target={target}
                line={line}
                position={`Comprobante ${place.index + 1} de ${lines.length}`}
                href={href}
                canReview={canReview}
                open={enlarged}
                onOpenChange={setEnlarged}
            />
        </div>
    );
}
