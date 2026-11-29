import { useState } from 'react';
import DatePicker from '@/components/humetria/date-picker';
import InputError from '@/components/humetria/input-error';
import PesosField from '@/components/pesos-field';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { pesosText } from '@/lib/expenses/pesos';
import type { ExpenseOption } from '@/types';

type Errors = Partial<Record<string, string>>;

/**
 * What the person spent of their advance, as the first line of a form (lienzo PortalSinFactura): how much, with the decimal
 * keyboard; its category and its day, side by side, the day on the design system's calendar (a sheet on the phone) and never after today; what it was;
 * and, without an invoice, the most the policy takes of each receipt like it.
 */
export default function PortalSpentLineFields({
    categories,
    today,
    receipt,
    errors,
}: {
    categories: ExpenseOption[];
    today: string;
    /** Whether it comes with its invoice, and the most the policy takes of a receipt without one. */
    receipt: { invoiced: boolean; noInvoiceCap: string | null };
    errors: Errors;
}) {
    const [categoryId, setCategoryId] = useState('');

    return (
        <>
            <PesosField
                name="lines[0][amount]"
                label="Monto"
                idPrefix="expense-line-0"
                error={errors['lines.0.amount']}
            />
            <div className="grid grid-cols-2 gap-2">
                <div className="grid min-w-0 content-start gap-2">
                    <Label htmlFor="expense-line-0-category">Categoría</Label>
                    <input
                        type="hidden"
                        name="lines[0][category_id]"
                        value={categoryId}
                    />
                    <Select value={categoryId} onValueChange={setCategoryId}>
                        <SelectTrigger
                            id="expense-line-0-category"
                            className="h-12 w-full"
                        >
                            <SelectValue
                                placeholder={
                                    receipt.invoiced
                                        ? 'La de la factura'
                                        : 'Elija'
                                }
                            />
                        </SelectTrigger>
                        <SelectContent>
                            {categories.map((category) => (
                                <SelectItem
                                    key={category.id}
                                    value={category.id}
                                >
                                    {category.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <InputError message={errors['lines.0.category_id']} />
                </div>
                <div className="grid min-w-0 content-start gap-2 [&_[data-slot=input-group]]:h-12">
                    <Label htmlFor="expense-line-0-spent-on">Día</Label>
                    <DatePicker
                        id="expense-line-0-spent-on"
                        name="lines[0][spent_on]"
                        required
                        max={today}
                        prompt="Elija una fecha"
                        voice="usted"
                        invalid={errors['lines.0.spent_on'] !== undefined}
                        describedBy="expense-line-0-spent-on-error"
                    />
                    <InputError
                        id="expense-line-0-spent-on-error"
                        message={errors['lines.0.spent_on']}
                    />
                </div>
            </div>
            <div className="grid gap-2">
                <Label htmlFor="expense-line-0-description">
                    Descripción (opcional)
                </Label>
                <Input
                    id="expense-line-0-description"
                    name="lines[0][description]"
                    maxLength={500}
                    className="h-12"
                />
                <InputError message={errors['lines.0.description']} />
            </div>
            {!receipt.invoiced && receipt.noInvoiceCap !== null && (
                <p className="text-meta text-muted-foreground">
                    Su empresa acepta hasta {pesosText(receipt.noInvoiceCap)}{' '}
                    por gasto sin factura; si pasa de ahí, se marca como fuera
                    de su política.
                </p>
            )}
            <InputError message={errors['lines'] ?? errors['request']} />
        </>
    );
}
