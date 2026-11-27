import { Camera } from 'lucide-react';
import { useState } from 'react';
import DatePicker from '@/components/humetria/date-picker';
import FileDropZone from '@/components/humetria/file-drop-zone';
import InputError from '@/components/humetria/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

/**
 * What a line of a reimbursement adds: the day it was spent (never after today), what it was, and its receipt, a photo
 * taken with the phone or a PDF. Without an invoice it is not deductible.
 */
export default function PortalSpentFields({
    index,
    today,
    errors,
}: {
    index: number;
    today: string;
    errors: Record<string, string | undefined>;
}) {
    const [day, setDay] = useState('');
    const id = `expense-line-${index}`;
    // A flat name, as the server expects it (PortalExpenseRequest): `receipt_0` is the receipt of the first line.
    const receiptError = errors[`receipt_${index}`];

    return (
        <>
            <div className="grid gap-2">
                <Label htmlFor={`${id}-spent-on`}>Día del gasto</Label>
                <DatePicker
                    id={`${id}-spent-on`}
                    name={`lines[${index}][spent_on]`}
                    max={today}
                    value={day}
                    onChange={setDay}
                    invalid={errors[`lines.${index}.spent_on`] !== undefined}
                    prompt="Elija una fecha"
                    voice="usted"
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
                />
                <InputError message={errors[`lines.${index}.description`]} />
            </div>
            <div className="grid gap-2">
                <p className="text-sm font-medium">Comprobante</p>
                <FileDropZone
                    id={`${id}-receipt`}
                    name={`receipt_${index}`}
                    accept="image/*,application/pdf"
                    icon={Camera}
                    title="Tomar foto o elegir archivo"
                    hint="La foto del ticket o el PDF. Sin factura no es deducible."
                    invalid={receiptError !== undefined}
                    describedBy={`${id}-receipt-error`}
                />
                <InputError id={`${id}-receipt-error`} message={receiptError} />
            </div>
        </>
    );
}
