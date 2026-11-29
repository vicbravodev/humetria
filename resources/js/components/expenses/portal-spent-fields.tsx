import PortalReceiptField from '@/components/expenses/portal-receipt-field';
import DatePicker from '@/components/humetria/date-picker';
import InputError from '@/components/humetria/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

/**
 * What a line of a reimbursement adds: the day it was spent on the design system's calendar (never after today, 48 px tall), what it was, and its receipt, with its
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
            <div className="grid gap-2 [&_[data-slot=input-group]]:h-12">
                <Label htmlFor={`${id}-spent-on`}>Día del gasto</Label>
                <DatePicker
                    id={`${id}-spent-on`}
                    name={`lines[${index}][spent_on]`}
                    required
                    max={today}
                    prompt="Elija una fecha"
                    voice="usted"
                    invalid={errors[`lines.${index}.spent_on`] !== undefined}
                    describedBy={`${id}-spent-on-error`}
                />
                <InputError
                    id={`${id}-spent-on-error`}
                    message={errors[`lines.${index}.spent_on`]}
                />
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
