import { Trash2 } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/humetria/input-error';
import PortalSpentFields from '@/components/expenses/portal-spent-fields';
import PesosField from '@/components/pesos-field';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import type { ExpenseOption } from '@/types';

/**
 * One line of the request: its category and the amount (estimated in an advance; spent, with its day and receipt, in a
 * reimbursement), and the way to take it out when there are more.
 */
export default function PortalLineField({
    index,
    spentBy,
    categories,
    errors,
    onAmount,
    onRemove,
}: {
    index: number;
    /** Today, Y-m-d, when the line is what was spent; null when it is estimated. */
    spentBy: string | null;
    categories: ExpenseOption[];
    errors: Record<string, string | undefined>;
    /** Told what is written as its amount, for the total. */
    onAmount: (text: string) => void;
    onRemove?: () => void;
}) {
    const [categoryId, setCategoryId] = useState('');
    const [invoiced, setInvoiced] = useState(false);
    const id = `expense-line-${index}`;
    // With an invoice the category may stay empty: the server takes the one its SAT key says.
    const fromInvoice = spentBy !== null && invoiced;

    return (
        <li className="grid gap-3 p-4">
            <div className="grid gap-2">
                <Label htmlFor={`${id}-category`}>Categoría</Label>
                <input
                    type="hidden"
                    name={`lines[${index}][category_id]`}
                    value={categoryId}
                />
                <Select value={categoryId} onValueChange={setCategoryId}>
                    <SelectTrigger
                        id={`${id}-category`}
                        className="h-12 w-full"
                    >
                        <SelectValue
                            placeholder={
                                fromInvoice
                                    ? 'La que diga la factura'
                                    : 'Elija una categoría'
                            }
                        />
                    </SelectTrigger>
                    <SelectContent>
                        {categories.map((category) => (
                            <SelectItem key={category.id} value={category.id}>
                                {category.name}
                            </SelectItem>
                        ))}
                    </SelectContent>
                </Select>
                {fromInvoice && (
                    <p className="text-sm text-muted-foreground">
                        Si no la elige, la tomamos de la factura.
                    </p>
                )}
                <InputError message={errors[`lines.${index}.category_id`]} />
            </div>
            <PesosField
                name={`lines[${index}][amount]`}
                label={spentBy === null ? 'Monto estimado' : 'Monto'}
                idPrefix={id}
                error={errors[`lines.${index}.amount`]}
                onValueChange={onAmount}
            />
            {spentBy !== null && (
                <PortalSpentFields
                    index={index}
                    today={spentBy}
                    invoiced={invoiced}
                    onInvoicedChange={setInvoiced}
                    errors={errors}
                />
            )}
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
