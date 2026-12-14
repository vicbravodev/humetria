import { Trash2 } from 'lucide-react';
import { useState } from 'react';
import PortalCategoryField from '@/components/expenses/portal-category-field';
import PortalLinePolicy from '@/components/expenses/portal-line-policy';
import PesosField from '@/components/pesos-field';
import { Button } from '@/components/ui/button';
import type { ExpenseOption, PortalPolicy } from '@/types';

/** One line of an advance: its category and the amount it is estimated in, and the way to take it out when there are more. */
export default function PortalLineField({
    index,
    categories,
    errors,
    policy,
    onAmount,
    onRemove,
}: {
    index: number;
    categories: ExpenseOption[];
    errors: Record<string, string | undefined>;
    /** The person's policy: past a cap of its category it asks why (C-17). */
    policy: PortalPolicy;
    /** Told what is written as its amount, for the total. */
    onAmount: (text: string) => void;
    onRemove?: () => void;
}) {
    const [categoryId, setCategoryId] = useState('');
    const [amount, setAmount] = useState('');
    const id = `expense-line-${index}`;

    return (
        <li className="grid scroll-mb-32 gap-3 p-4">
            <PortalCategoryField
                index={index}
                categories={categories}
                value={categoryId}
                onChange={setCategoryId}
                fromInvoice={false}
                error={errors[`lines.${index}.category_id`]}
            />
            <PesosField
                name={`lines[${index}][amount]`}
                label="Monto estimado"
                idPrefix={id}
                error={errors[`lines.${index}.amount`]}
                onValueChange={(text) => {
                    setAmount(text);
                    onAmount(text);
                }}
            />
            <PortalLinePolicy
                index={index}
                line={{ categoryId, amount, withoutInvoice: false }}
                policy={policy}
                restCents={0}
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
