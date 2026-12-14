import { useState } from 'react';
import PortalLinePolicy from '@/components/expenses/portal-line-policy';
import PortalSpentCategory from '@/components/expenses/portal-spent-category';
import PortalSpentDay from '@/components/expenses/portal-spent-day';
import InputError from '@/components/humetria/input-error';
import PesosField from '@/components/pesos-field';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { usedWithoutInvoice } from '@/lib/expenses/overrun';
import type { ExpenseOption, PortalPolicy } from '@/types';

type Errors = Partial<Record<string, string>>;

/** What an expense says, as it was kept: to change it («Por enviar»). */
export type SpentLineValues = {
    amount: string;
    categoryId: string;
    spentOn: string;
    description: string | null;
};

/** A new expense: nothing said yet. */
const BLANK: Omit<SpentLineValues, 'spentOn'> & { spentOn: undefined } = {
    amount: '',
    categoryId: '',
    spentOn: undefined,
    description: null,
};

/**
 * What the person spent, as the first line of a form (lienzo PortalSinFactura): how much, with the decimal keyboard; its
 * category and its day, side by side, the day on the design system's calendar (a sheet on the phone) and never after today;
 * what it was; and, without an invoice, the most the policy takes of each receipt like it and of the request (C-17), and why
 * it goes past it unless that is asked later (`asksWhy`). Kept to ask for later («Por enviar»), its fields go by their own
 * names (`flat`: `amount`, not `lines[0][amount]`), and it may start from what it said (`initial`).
 */
export default function PortalSpentLineFields({
    categories,
    today,
    receipt,
    errors,
    flat = false,
    asksWhy = true,
    initial,
}: {
    categories: ExpenseOption[];
    today: string;
    /** Whether it comes with its invoice, and the most the policy takes without one, of each and of the request. */
    receipt: { invoiced: boolean; policy: PortalPolicy };
    errors: Errors;
    flat?: boolean;
    asksWhy?: boolean;
    initial?: SpentLineValues;
}) {
    const start = initial ?? BLANK;
    const [categoryId, setCategoryId] = useState(start.categoryId);
    const [amount, setAmount] = useState(start.amount);
    const { policy } = receipt;
    const name = (field: string) => (flat ? field : `lines[0][${field}]`);
    const error = (field: string) => errors[flat ? field : `lines.0.${field}`];

    return (
        <>
            <PesosField
                name={name('amount')}
                label="Monto"
                idPrefix="expense-line-0"
                defaultValue={start.amount}
                error={error('amount')}
                onValueChange={setAmount}
            />
            <div className="grid grid-cols-2 gap-2">
                <PortalSpentCategory
                    name={name('category_id')}
                    categories={categories}
                    choice={{
                        value: categoryId,
                        onChange: setCategoryId,
                        invoiced: receipt.invoiced,
                    }}
                    error={error('category_id')}
                />
                <PortalSpentDay
                    name={name('spent_on')}
                    today={today}
                    initial={start.spentOn}
                    error={error('spent_on')}
                />
            </div>
            <div className="grid gap-2">
                <Label htmlFor="expense-line-0-description" optional>
                    Descripción
                </Label>
                <Input
                    id="expense-line-0-description"
                    name={name('description')}
                    defaultValue={start.description ?? ''}
                    maxLength={500}
                    className="h-12"
                />
                <InputError message={error('description')} />
            </div>
            <PortalLinePolicy
                index={0}
                line={{ categoryId, amount, withoutInvoice: !receipt.invoiced }}
                policy={policy}
                restCents={usedWithoutInvoice(policy.noInvoice)}
                error={error('overrun_reason')}
                tellsCaps
                asksWhy={asksWhy}
            />
            <InputError message={errors['lines'] ?? errors['request']} />
        </>
    );
}
