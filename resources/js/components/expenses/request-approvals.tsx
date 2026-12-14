import { Badge } from '@/components/ui/badge';
import { shortDate } from '@/lib/leave/format';
import type { ExpenseApprovalStep } from '@/types';

const TONES: Record<
    ExpenseApprovalStep['decision'],
    'success' | 'destructive' | 'secondary'
> = {
    approved: 'success',
    rejected: 'destructive',
    skipped: 'secondary',
    escalated: 'secondary',
};

/**
 * Each step a request went through, the first first: the level or accounting, who, what and when, and why a rejection. To
 * accounting, a decision of its own it undid is marked so (C-29).
 */
export default function RequestApprovals({
    approvals,
}: {
    approvals: ExpenseApprovalStep[];
}) {
    return (
        <section aria-labelledby="expense-approvals" className="grid gap-3">
            <h2 id="expense-approvals" className="text-h3">
                Aprobaciones
            </h2>
            {approvals.length === 0 ? (
                <p className="text-base text-muted-foreground">
                    Nadie la ha respondido aún.
                </p>
            ) : (
                <ol className="divide-y card">
                    {approvals.map((approval) => (
                        <li key={approval.id} className="grid gap-1 p-4">
                            <span className="flex flex-wrap items-center justify-between gap-x-4 gap-y-1">
                                <span className="font-medium">
                                    {approval.step} · {approval.who}
                                </span>
                                <span className="flex flex-wrap gap-2">
                                    {approval.undone && (
                                        <Badge variant="outline">
                                            Deshecha
                                        </Badge>
                                    )}
                                    <Badge variant={TONES[approval.decision]}>
                                        {approval.decisionLabel}
                                    </Badge>
                                </span>
                            </span>
                            <span className="text-sm text-muted-foreground">
                                {shortDate(approval.decidedOn)}
                            </span>
                            {approval.reason !== null && (
                                <span className="text-base">
                                    Motivo: {approval.reason}
                                </span>
                            )}
                        </li>
                    ))}
                </ol>
            )}
        </section>
    );
}
