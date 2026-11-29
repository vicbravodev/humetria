import { Camera, FileCode, FileText } from 'lucide-react';
import FileDropZone from '@/components/humetria/file-drop-zone';
import InputError from '@/components/humetria/input-error';
import SegmentedControl from '@/components/humetria/segmented-control';

/**
 * The receipt of a line of a reimbursement: the XML of its invoice, deductible, with its PDF when the person has it; or,
 * without an invoice, a photo taken with the phone or a PDF, not deductible. Flat names, as the server expects them
 * (PortalExpenseRequest): `invoice_0` and `receipt_0` are those of the first line.
 */
export default function PortalReceiptField({
    index,
    invoiced,
    onInvoicedChange,
    errors,
}: {
    index: number;
    invoiced: boolean;
    onInvoicedChange: (invoiced: boolean) => void;
    errors: Record<string, string | undefined>;
}) {
    const id = `expense-line-${index}`;
    const invoiceError = errors[`invoice_${index}`];
    const receiptError = errors[`receipt_${index}`];

    return (
        <div className="grid gap-2">
            <SegmentedControl
                name={`expense-line-${index}-invoiced`}
                label="Comprobante"
                options={[
                    { value: 'invoice', label: 'Con factura' },
                    { value: 'ticket', label: 'Sin factura' },
                ]}
                value={invoiced ? 'invoice' : 'ticket'}
                onChange={(value) => onInvoicedChange(value === 'invoice')}
            />
            {invoiced && (
                <>
                    <FileDropZone
                        id={`${id}-invoice`}
                        name={`invoice_${index}`}
                        accept=".xml,text/xml,application/xml"
                        icon={FileCode}
                        title="Elegir el XML de la factura"
                        hint="El archivo .xml que le enviaron. Con él, el gasto es deducible."
                        invalid={invoiceError !== undefined}
                        describedBy={`${id}-invoice-error`}
                    />
                    <InputError
                        id={`${id}-invoice-error`}
                        message={invoiceError}
                    />
                </>
            )}
            <FileDropZone
                id={`${id}-receipt`}
                name={`receipt_${index}`}
                accept={
                    invoiced ? 'application/pdf' : 'image/*,application/pdf'
                }
                icon={invoiced ? FileText : Camera}
                title={
                    invoiced
                        ? 'Agregar el PDF de la factura'
                        : 'Tomar foto o elegir archivo'
                }
                optional={invoiced}
                hint={
                    invoiced
                        ? 'Si también lo tiene, ayuda a revisarla.'
                        : 'La foto del ticket o el PDF. Sin factura no es deducible.'
                }
                invalid={receiptError !== undefined}
                describedBy={`${id}-receipt-error`}
            />
            <InputError id={`${id}-receipt-error`} message={receiptError} />
        </div>
    );
}
