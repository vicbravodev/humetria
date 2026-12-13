import { Form } from '@inertiajs/react';
import { useState } from 'react';
import PortalProjectField from '@/components/expenses/portal-project-field';
import PortalReasonField from '@/components/expenses/portal-reason-field';
import PortalSendRow from '@/components/expenses/portal-send-row';
import BottomSheet from '@/components/humetria/bottom-sheet';
import GroupHeading from '@/components/humetria/group-heading';
import InputError from '@/components/humetria/input-error';
import { Button } from '@/components/ui/button';
import { markedCents, sendable } from '@/lib/expenses/pending';
import { pesosText } from '@/lib/expenses/pesos';
import { store } from '@/routes/portal/expenses/reimbursements';
import type {
    ExpenseOption,
    PortalPendingExpense,
    PortalPolicy,
} from '@/types';

/** What the sheet of «Pedir reembolso» needs from «Mis gastos». */
export type SendContext = {
    slug: string;
    pending: PortalPendingExpense[];
    /** How many expenses one reimbursement takes (AddProofLine::MOST_LINES). */
    maxLines: number;
    caps: PortalPolicy['caps'];
    projects: ExpenseOption[];
};

/**
 * «Pedir reembolso» (lienzo GV2Portal): what the person kept, marked unless it waits for its receipt (as many as a
 * reimbursement takes), why past the policy for each that goes and needs it (P14), what it was for and the project; the
 * button says how much. What is unmarked stays in «Por enviar». The server says what is missing, by expense.
 */
export default function PortalSendReimbursement({
    context,
    open,
    onOpenChange,
    onAddReceipt,
}: {
    context: SendContext;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onAddReceipt: (id: string) => void;
}) {
    const [checked, setChecked] = useState<string[] | null>(null);
    const marked = checked ?? sendable(context.pending, context.maxLines);
    const total = markedCents(context.pending, marked);
    const toggle = (id: string, next: boolean) =>
        setChecked(next ? [...marked, id] : marked.filter((one) => one !== id));
    const close = (next: boolean) => {
        setChecked(null);
        onOpenChange(next);
    };

    return (
        <BottomSheet
            open={open}
            onOpenChange={close}
            title="Pedir reembolso"
            description="Elija sus gastos y diga para qué fueron."
        >
            <Form
                {...store.form(context.slug)}
                noValidate
                options={{ preserveScroll: true }}
                onSuccess={() => close(false)}
                className="flex flex-col"
            >
                {({ processing, errors }) => (
                    <>
                        <div className="grid content-start gap-5 pb-5">
                            <section aria-labelledby="expense-send-list">
                                <GroupHeading id="expense-send-list">
                                    Gastos de este reembolso
                                </GroupHeading>
                                <ul className="divide-y">
                                    {context.pending.map((expense) => (
                                        <PortalSendRow
                                            key={expense.id}
                                            expense={expense}
                                            state={{
                                                checked: marked.includes(
                                                    expense.id,
                                                ),
                                                full:
                                                    marked.length >=
                                                    context.maxLines,
                                                onCheck: (next) =>
                                                    toggle(expense.id, next),
                                                onAddReceipt: () => {
                                                    close(false);
                                                    onAddReceipt(expense.id);
                                                },
                                                caps: context.caps,
                                            }}
                                            errors={errors}
                                        />
                                    ))}
                                </ul>
                                <p className="text-meta text-muted-foreground">
                                    El que desmarque se queda en «Por enviar».
                                </p>
                                <InputError message={errors['pending_ids']} />
                            </section>
                            <PortalReasonField
                                id="expense-send-reason"
                                label="¿Para qué fue?"
                                error={errors['reason']}
                            />
                            <PortalProjectField
                                projects={context.projects}
                                error={errors['project_id']}
                            />
                            <InputError message={errors['request']} />
                        </div>
                        <div className="sticky bottom-0 -mx-4 border-t bg-popover px-4 pt-3 pb-[max(1rem,env(safe-area-inset-bottom))]">
                            <Button
                                type="submit"
                                loading={processing}
                                className="h-14 w-full text-lg font-semibold"
                            >
                                Pedir reembolso de{' '}
                                {pesosText((total / 100).toFixed(2))}
                            </Button>
                        </div>
                    </>
                )}
            </Form>
        </BottomSheet>
    );
}
