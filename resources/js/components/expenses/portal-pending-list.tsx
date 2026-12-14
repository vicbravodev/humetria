import ReviewAmount from '@/components/expenses/review-amount';
import GroupHeading from '@/components/humetria/group-heading';
import GroupedList from '@/components/humetria/grouped-list';
import ListRow from '@/components/humetria/list-row';
import { Badge } from '@/components/ui/badge';
import { shortDate } from '@/lib/leave/format';
import type { PortalPendingExpense } from '@/types';

/** «9 dic · Fiesta Inn Monterrey»: the day of an expense and what it was (or who issued its invoice). */
function metaOf(expense: PortalPendingExpense): string {
    const what = expense.description ?? expense.invoice?.issuer ?? null;

    return [shortDate(expense.spentOn), what]
        .filter((part) => part !== null)
        .join(' · ');
}

/**
 * What the person keeps to ask for later, in one grouped list (lienzo GV2Portal, «Por enviar · 3»): each with its category,
 * whether it goes past the policy or still waits for its receipt, its day and its amount; a row opens it in a sheet.
 */
export default function PortalPendingList({
    pending,
    onOpen,
}: {
    pending: PortalPendingExpense[];
    onOpen: (id: string) => void;
}) {
    if (pending.length === 0) {
        return null;
    }

    return (
        <section aria-labelledby="expense-pending" className="grid gap-3">
            <GroupHeading id="expense-pending">
                Por enviar · {pending.length}
            </GroupHeading>
            <GroupedList>
                {pending.map((expense) => (
                    <ListRow
                        key={expense.id}
                        title={expense.category}
                        badge={
                            <>
                                {expense.exceedsPolicy && (
                                    <Badge variant="warning">
                                        Excede la política
                                    </Badge>
                                )}
                                {expense.receipt === null && (
                                    <Badge variant="warning">
                                        Falta comprobante
                                    </Badge>
                                )}
                            </>
                        }
                        meta={metaOf(expense)}
                        value={<ReviewAmount amount={expense.amount} />}
                        onSelect={() => onOpen(expense.id)}
                    />
                ))}
            </GroupedList>
        </section>
    );
}
