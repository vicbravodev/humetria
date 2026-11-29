import PortalReceiptField from '@/components/expenses/portal-receipt-field';
import InputError from '@/components/humetria/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

/**
 * What a line of a reimbursement adds: the day it was spent (never after today), what it was, and its receipt, with its
 * invoice or without one (PortalReceiptField).
 */
export default function PortalSpentFields({
    index,
    today,
    invoiced,
    onInvoicedChange,
    errors,
}: {
    index: number;
    today: string;
    invoiced: boolean;
    onInvoicedChange: (invoiced: boolean) => void;
    errors: Record<string, string | undefined>;
}) {
    const id = `expense-line-${index}`;

    return (
        <>
            <div className="grid gap-2">
                <Label htmlFor={`${id}-spent-on`}>Día del gasto</Label>
                <Input
                    id={`${id}-spent-on`}
                    name={`lines[${index}][spent_on]`}
                    type="date"
                    max={today}
                    className="h-12"
                    aria-invalid={
                        errors[`lines.${index}.spent_on`] === undefined
                            ? undefined
                            : true
                    }
                />
                <InputError message={errors[`lines.${index}.spent_on`]} />
            </div>
            <div className="grid gap-2">
                <Label htmlFor={`${id}-description`}>
                    Descripción (opcional)
                </Label>
                <Input
                    id={`${id}-description`}
                    name={`lines[${index}][description]`}
                    maxLength={500}
                    className="h-12"
                />
                <InputError message={errors[`lines.${index}.description`]} />
            </div>
            <PortalReceiptField
                index={index}
                invoiced={invoiced}
                onInvoicedChange={onInvoicedChange}
                errors={errors}
            />
        </>
    );
}
