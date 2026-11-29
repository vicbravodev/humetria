import { Camera, FileText } from 'lucide-react';
import PortalReceiptSheet from '@/components/expenses/portal-receipt-sheet';
import PortalSpentLineFields from '@/components/expenses/portal-spent-line-fields';
import FileDropZone from '@/components/humetria/file-drop-zone';
import GroupHeading from '@/components/humetria/group-heading';
import { usePortalReceipt } from '@/hooks/use-portal-receipt';
import { store } from '@/routes/portal/expenses/lines';
import type { ExpenseOption, PortalNoInvoice } from '@/types';

/**
 * «Agregar gasto» of an advance being proven (lienzo PortalComprobar): the camera first, straight to the back of the phone,
 * or the invoice from the phone's files; either opens the sheet with it ready, to say how much, of what and which day.
 */
export default function PortalAddExpense({
    slug,
    requestId,
    today,
    categories,
    noInvoice,
}: {
    slug: string;
    requestId: string;
    today: string;
    categories: ExpenseOption[];
    noInvoice: PortalNoInvoice | null;
}) {
    const receipt = usePortalReceipt();

    return (
        <section aria-labelledby="expense-add" className="grid gap-3">
            <GroupHeading id="expense-add">Agregar gasto</GroupHeading>
            <div className="grid grid-cols-2 gap-2">
                <FileDropZone
                    look="tile"
                    id="expense-photo"
                    accept="image/*"
                    capture
                    icon={Camera}
                    title="Tomar foto"
                    onFiles={([file]) => {
                        if (file !== undefined) {
                            receipt.take(file);
                        }
                    }}
                />
                <FileDropZone
                    look="tile"
                    id="expense-file"
                    accept=".xml,text/xml,application/xml,application/pdf"
                    icon={FileText}
                    title="Subir factura"
                    onFiles={([file]) => {
                        if (file !== undefined) {
                            receipt.take(file);
                        }
                    }}
                />
            </div>
            <p className="text-center text-meta text-muted-foreground">
                Factura en XML o PDF, o foto del ticket si no le dieron factura.
            </p>
            <PortalReceiptSheet
                title="Agregar gasto"
                description="Lo que gastó del anticipo, con su factura o su ticket."
                form={store.form({ tenant: slug, request: requestId })}
                submit="Agregar gasto"
                receipt={receipt}
            >
                {(errors) => (
                    <PortalSpentLineFields
                        categories={categories}
                        today={today}
                        receipt={{ invoiced: receipt.invoiced, noInvoice }}
                        errors={errors}
                    />
                )}
            </PortalReceiptSheet>
        </section>
    );
}
