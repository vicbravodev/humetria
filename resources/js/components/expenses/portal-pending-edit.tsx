import { Form } from '@inertiajs/react';
import PortalSpentLineFields from '@/components/expenses/portal-spent-line-fields';
import { Button } from '@/components/ui/button';
import { update } from '@/routes/portal/expenses/pending';
import type {
    ExpenseOption,
    PortalPendingExpense,
    PortalPolicy,
} from '@/types';

/**
 * Changing what an expense kept to ask for later says: how much, of what, which day and what it was, starting from what it
 * says now. Why it goes past the policy is asked when it is sent. Its receipt changes apart.
 */
export default function PortalPendingEdit({
    slug,
    expense,
    today,
    categories,
    policy,
    onDone,
}: {
    slug: string;
    expense: PortalPendingExpense;
    today: string;
    categories: ExpenseOption[];
    policy: PortalPolicy;
    onDone: () => void;
}) {
    return (
        <Form
            {...update.form({ tenant: slug, pending: expense.id })}
            noValidate
            options={{ preserveScroll: true }}
            onSuccess={onDone}
            className="grid gap-5 pt-2"
        >
            {({ processing, errors }) => (
                <>
                    <PortalSpentLineFields
                        categories={categories}
                        today={today}
                        receipt={{
                            invoiced: expense.receipt === 'xml',
                            policy,
                        }}
                        errors={errors}
                        flat
                        asksWhy={false}
                        initial={{
                            amount: expense.amount,
                            categoryId: expense.categoryId,
                            spentOn: expense.spentOn,
                            description: expense.description,
                        }}
                    />
                    <div className="grid gap-2">
                        <Button
                            type="submit"
                            loading={processing}
                            className="h-12 w-full"
                        >
                            Guardar cambios
                        </Button>
                        <Button
                            type="button"
                            variant="ghost"
                            className="h-12 w-full"
                            onClick={onDone}
                        >
                            Volver
                        </Button>
                    </div>
                </>
            )}
        </Form>
    );
}
