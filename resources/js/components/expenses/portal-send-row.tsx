import PortalOverrunField from '@/components/expenses/portal-overrun-field';
import ReviewAmount from '@/components/expenses/review-amount';
import InputError from '@/components/humetria/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { asksWhy, overrunText } from '@/lib/expenses/pending';
import { shortDate } from '@/lib/leave/format';
import type { PortalPendingExpense, PortalPolicy } from '@/types';

type Errors = Partial<Record<string, string>>;

/**
 * One expense of «Por enviar» in the sheet of «Pedir reembolso» (lienzo GV2Portal): marked, it goes (`pending_ids[]`) and,
 * past the policy with nobody saying why yet, asks why now (P14); one without its receipt cannot go, and says where to add it.
 */
export default function PortalSendRow({
    expense,
    state,
    errors,
}: {
    expense: PortalPendingExpense;
    state: {
        checked: boolean;
        /** Off when the reimbursement already takes as many as it can. */
        full: boolean;
        onCheck: (checked: boolean) => void;
        onAddReceipt: () => void;
        caps: PortalPolicy['caps'];
    };
    errors: Errors;
}) {
    const id = `expense-send-${expense.id}`;
    const missing = expense.receipt === null;
    const why = errors[`pending.${expense.id}.overrun_reason`];

    return (
        <li className="grid gap-3 py-3">
            <div className="flex items-start gap-3">
                <Checkbox
                    id={id}
                    checked={state.checked}
                    disabled={missing || (state.full && !state.checked)}
                    onCheckedChange={(next) => state.onCheck(next === true)}
                    className="mt-1"
                />
                <label htmlFor={id} className="grid min-w-0 flex-1 gap-1">
                    <span className="flex items-start justify-between gap-3">
                        <span className="min-w-0 font-semibold break-words">
                            {expense.category}
                        </span>
                        <ReviewAmount amount={expense.amount} />
                    </span>
                    <span className="text-meta text-muted-foreground">
                        {shortDate(expense.spentOn)}
                        {expense.description !== null &&
                            ` · ${expense.description}`}
                    </span>
                    {expense.exceedsPolicy && (
                        <span>
                            <Badge variant="warning">Excede la política</Badge>
                        </span>
                    )}
                </label>
            </div>
            {state.checked && (
                <input type="hidden" name="pending_ids[]" value={expense.id} />
            )}
            {missing && (
                <p className="flex flex-wrap items-center gap-x-2 pl-8 text-meta text-muted-foreground">
                    No entra sin comprobante.
                    <Button
                        type="button"
                        variant="link"
                        className="h-12 px-0"
                        onClick={state.onAddReceipt}
                    >
                        Agregar comprobante
                    </Button>
                </p>
            )}
            <InputError message={errors[`pending.${expense.id}.receipt`]} />
            {state.checked && asksWhy(expense, why) && (
                <div className="pl-8">
                    <PortalOverrunField
                        field={{
                            id: `${id}-overrun`,
                            name: `overrun_reasons[${expense.id}]`,
                        }}
                        hint={overrunText(expense, state.caps)}
                        error={why}
                    />
                </div>
            )}
        </li>
    );
}
