import { Camera, FileCode, FileText } from 'lucide-react';
import FileDropZone from '@/components/humetria/file-drop-zone';
import InputError from '@/components/humetria/input-error';
import SegmentedControl from '@/components/humetria/segmented-control';
import type { PortalReceipt, ReceiptNames } from '@/hooks/use-portal-receipt';

type Errors = Partial<Record<string, string>>;

/**
 * What proves a receipt: with its invoice, the XML (deductible) and its PDF if the person has it; without one, the photo of
 * the ticket, big, from the camera or the phone's photos and files, not deductible. The flat names the server expects
 * (`names`: those of the first line, `invoice_0` and `receipt_0`, or of an expense kept to ask for later).
 */
export default function PortalReceiptChoice({
    receipt,
    names,
    errors,
}: {
    receipt: PortalReceipt;
    names: ReceiptNames;
    errors: Errors;
}) {
    return (
        <>
            <SegmentedControl
                label="Comprobante"
                options={[
                    { value: 'invoice', label: 'Con factura' },
                    { value: 'ticket', label: 'Sin factura' },
                ]}
                value={receipt.invoiced ? 'invoice' : 'ticket'}
                onChange={(value) => receipt.setInvoiced(value === 'invoice')}
            />
            {receipt.invoiced ? (
                <div className="grid gap-2">
                    <FileDropZone
                        look="tile"
                        id="expense-line-0-invoice"
                        accept=".xml,text/xml,application/xml"
                        icon={FileCode}
                        title={
                            receipt.invoice === null
                                ? 'Elegir el XML de la factura'
                                : `Listo: ${receipt.invoice.name}`
                        }
                        hint={
                            receipt.invoice === null
                                ? 'El archivo .xml que le enviaron. Con él, el gasto es deducible.'
                                : 'Toque para cambiarlo'
                        }
                        onFiles={([file]) => {
                            if (file !== undefined) {
                                receipt.setInvoice(file);
                            }
                        }}
                    />
                    <InputError
                        id="expense-line-0-invoice-error"
                        message={errors[names.invoice]}
                    />
                    <FileDropZone
                        id="expense-line-0-receipt"
                        name={names.receipt}
                        accept="application/pdf"
                        icon={FileText}
                        title="Agregar el PDF de la factura"
                        optional
                        hint="Si también lo tiene, ayuda a revisarla."
                        invalid={errors[names.receipt] !== undefined}
                        describedBy="expense-line-0-receipt-error"
                    />
                </div>
            ) : (
                <div className="grid gap-2">
                    <FileDropZone
                        look="tile"
                        id="expense-line-0-photo"
                        accept="image/*,application/pdf"
                        icon={Camera}
                        tall
                        title={
                            receipt.photo === null
                                ? 'Tomar foto del ticket'
                                : `Listo: ${receipt.photo.name}`
                        }
                        hint={
                            receipt.photo === null
                                ? 'o elegir de sus fotos o archivos'
                                : 'Toque para cambiarlo'
                        }
                        onFiles={([file]) => {
                            if (file !== undefined) {
                                receipt.setPhoto(file);
                            }
                        }}
                    />
                    <p className="text-meta text-muted-foreground">
                        Sin factura no es deducible.
                    </p>
                </div>
            )}
            <InputError
                id="expense-line-0-receipt-error"
                message={errors[names.receipt]}
            />
        </>
    );
}
