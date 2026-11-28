import { contextCells } from '@/lib/expenses/review-context';
import type { ExpenseApprovalStep, ExpenseRequestDetail } from '@/types';

/**
 * The strip over the review (lienzo Revisión): who asked and where they work, the days and the project, who approved it and
 * when it was given, and until when it is to be proven. Four cells a hairline apart, that go two by two and then one under
 * the other as the page narrows.
 */
export default function ReviewContext({
    request,
    approvals,
    today,
}: {
    request: ExpenseRequestDetail;
    approvals: ExpenseApprovalStep[];
    today: string;
}) {
    return (
        <section
            aria-label="De quién y de cuándo"
            className="@container overflow-hidden card"
        >
            <dl className="grid gap-px bg-border @xl:grid-cols-2 @5xl:grid-cols-4">
                {contextCells(request, approvals, today).map((cell) => (
                    <div
                        key={cell.label}
                        className="flex min-w-0 flex-col gap-1 bg-card p-6"
                    >
                        <dt className="text-caption text-muted-foreground uppercase">
                            {cell.label}
                        </dt>
                        <dd className="font-medium break-words">
                            {cell.value}
                        </dd>
                        {cell.meta !== null && (
                            <dd className="text-meta text-muted-foreground">
                                {cell.meta}
                            </dd>
                        )}
                    </div>
                ))}
            </dl>
        </section>
    );
}
