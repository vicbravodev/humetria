import { Trash2 } from 'lucide-react';
import { useState } from 'react';
import PortalCategoryField from '@/components/expenses/portal-category-field';
import PortalLinePolicy from '@/components/expenses/portal-line-policy';
import PortalSpentFields from '@/components/expenses/portal-spent-fields';
import PesosField from '@/components/pesos-field';
import { Button } from '@/components/ui/button';
import type { ExpenseOption, PortalPolicy } from '@/types';

/**
 * One line of the request: its category and the amount (estimated in an advance; spent, with its day and receipt, in a
 * reimbursement), and the way to take it out when there are more.
 */
export default function PortalLineField({
    index,
    spentBy,
    categories,
    errors,
    policy,
    onAmount,
    onInvoiced,
    onRemove,
}: {
    index: number;
    /** Today, Y-m-d, when the line is what was spent; null when it is estimated. */
    spentBy: string | null;
    categories: ExpenseOption[];
    errors: Record<string, string | undefined>;
    /** The person's policy, and what the lines before this one add up without invoice (C-17). */
    policy: PortalPolicy & { restCents: number };
    /** Told what is written as its amount, for the total. */
    onAmount: (text: string) => void;
    /** Told whether it comes with its invoice, for the cap per request. */
    onInvoiced: (invoiced: boolean) => void;
    onRemove?: () => void;
}) {
    const [categoryId, setCategoryId] = useState('');
    const [amount, setAmount] = useState('');
    const [invoiced, setInvoiced] = useState(false);
    const id = `expense-line-${index}`;
    // With an invoice the category may stay empty: the server takes the one its SAT key says.
    const fromInvoice = spentBy !== null && invoiced;

    return (
        <li className="grid scroll-mb-32 gap-3 p-4">
            <PortalCategoryField
                index={index}
                categories={categories}
                value={categoryId}
                onChange={setCategoryId}
                fromInvoice={fromInvoice}
                error={errors[`lines.${index}.category_id`]}
            />
            <PesosField
                name={`lines[${index}][amount]`}
                label={spentBy === null ? 'Monto estimado' : 'Monto'}
                idPrefix={id}
                error={errors[`lines.${index}.amount`]}
                onValueChange={(text) => {
                    setAmount(text);
                    onAmount(text);
                }}
            />
            {spentBy !== null && (
                <PortalSpentFields
                    index={index}
                    today={spentBy}
                    invoiced={invoiced}
                    onInvoicedChange={(withInvoice) => {
                        setInvoiced(withInvoice);
                        onInvoiced(withInvoice);
                    }}
                    errors={errors}
                />
            )}
            <PortalLinePolicy
                index={index}
                line={{
                    categoryId,
                    amount,
                    withoutInvoice: spentBy !== null && !invoiced,
                }}
                policy={policy}
                restCents={policy.restCents}
                error={errors[`lines.${index}.overrun_reason`]}
            />
            {onRemove !== undefined && (
                <Button
                    type="button"
                    variant="ghost"
                    className="h-12 w-fit"
                    onClick={onRemove}
                >
                    <Trash2 aria-hidden />
                    Quitar concepto
                </Button>
            )}
        </li>
    );
}
