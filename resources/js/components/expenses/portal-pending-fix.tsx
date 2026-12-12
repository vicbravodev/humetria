import { useState } from 'react';
import PortalPendingActions, {
    type PendingMode,
} from '@/components/expenses/portal-pending-actions';
import PortalPendingEdit from '@/components/expenses/portal-pending-edit';
import PortalPendingFacts from '@/components/expenses/portal-pending-facts';
import PortalPendingMove from '@/components/expenses/portal-pending-move';
import BottomSheet from '@/components/humetria/bottom-sheet';
import { pesosWithCode } from '@/lib/expenses/pesos';
import type {
    ExpenseOption,
    PortalOpenAdvance,
    PortalPendingExpense,
    PortalPolicy,
} from '@/types';

/** What the sheet of an expense kept to ask for later needs from «Mis gastos». */
export type PendingFixContext = {
    slug: string;
    /** Whether their center has Gastos on: with it off, the expense is only shown (P6). */
    canAsk: boolean;
    today: string;
    categories: ExpenseOption[];
    policy: PortalPolicy;
    advances: PortalOpenAdvance[];
};

/**
 * An expense of «Por enviar» opened from its row, in a BottomSheet: all that is known of it, and what can be done with it
 * while Gastos is on: its receipt (the camera opens at once, or the invoice from the files, in the sheet of «Mis gastos»),
 * correcting what it says, moving it to an advance whose money was given, and taking it out after asking.
 */
export default function PortalPendingFix({
    context,
    expense,
    onClose,
    onReceipt,
}: {
    context: PendingFixContext;
    expense: PortalPendingExpense;
    onClose: () => void;
    onReceipt: (file: File | null) => void;
}) {
    const [mode, setMode] = useState<PendingMode>('facts');
    const back = () => setMode('facts');

    return (
        <BottomSheet
            open
            onOpenChange={(open) => {
                if (!open) {
                    onClose();
                }
            }}
            title={expense.category}
            description={pesosWithCode(expense.amount)}
        >
            {mode === 'edit' && (
                <PortalPendingEdit
                    slug={context.slug}
                    expense={expense}
                    today={context.today}
                    categories={context.categories}
                    policy={context.policy}
                    onDone={back}
                />
            )}
            {mode === 'move' && (
                <PortalPendingMove
                    slug={context.slug}
                    expense={expense}
                    advances={context.advances}
                    onDone={back}
                />
            )}
            {mode === 'facts' && (
                <div className="grid gap-4 pt-2 pb-4">
                    <PortalPendingFacts slug={context.slug} expense={expense} />
                    {context.canAsk && (
                        <PortalPendingActions
                            slug={context.slug}
                            expense={expense}
                            movable={context.advances.length > 0}
                            onMode={setMode}
                            onReceipt={onReceipt}
                        />
                    )}
                </div>
            )}
        </BottomSheet>
    );
}
