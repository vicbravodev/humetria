import { Camera, FileText } from 'lucide-react';
import PortalReceiptSheet from '@/components/expenses/portal-receipt-sheet';
import PortalSpentLineFields from '@/components/expenses/portal-spent-line-fields';
import FileDropZone from '@/components/humetria/file-drop-zone';
import GroupHeading from '@/components/humetria/group-heading';
import { Button } from '@/components/ui/button';
import { PENDING_RECEIPT, usePortalReceipt } from '@/hooks/use-portal-receipt';
import { store } from '@/routes/portal/expenses/pending';
import type { ExpenseOption, PortalPolicy } from '@/types';

/**
 * «Agregar gasto» of «Por enviar» (lienzo GV2Portal): the camera first, or the invoice from the phone's files; either opens
 * the sheet of proving an advance with it ready, without «¿Cómo lo pagó?», to say how much, of what and which day. It is
 * kept at once, also without its receipt yet («Falta comprobante»): why it goes past the policy is asked when it is sent.
 */
export default function PortalCaptureExpense({
    slug,
    today,
    categories,
    policy,
}: {
    slug: string;
    today: string;
    categories: ExpenseOption[];
    policy: PortalPolicy;
}) {
    const receipt = usePortalReceipt();
    const take = ([file]: File[]) => {
        if (file !== undefined) {
            receipt.take(file);
        }
    };
    const withoutReceipt = !receipt.invoiced && receipt.photo === null;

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
                    onFiles={take}
                />
                <FileDropZone
                    look="tile"
                    id="expense-file"
                    accept=".xml,text/xml,application/xml,application/pdf"
                    icon={FileText}
                    title="Subir factura"
                    onFiles={take}
                />
            </div>
            <p className="text-center text-meta text-muted-foreground">
                Factura en XML o PDF, o foto del ticket si no le dieron factura.
            </p>
            <Button
                type="button"
                variant="ghost"
                className="h-12 w-full"
                onClick={() => receipt.start(false)}
            >
                Agregar sin comprobante
            </Button>
            <PortalReceiptSheet
                title="Agregar gasto"
                description="Lo que gastó, con su factura o su ticket."
                form={store.form(slug)}
                submit={
                    withoutReceipt ? 'Guardar sin comprobante' : 'Guardar gasto'
                }
                receipt={receipt}
                names={PENDING_RECEIPT}
            >
                {(errors) => (
                    <>
                        <PortalSpentLineFields
                            categories={categories}
                            today={today}
                            receipt={{ invoiced: receipt.invoiced, policy }}
                            errors={errors}
                            flat
                            asksWhy={false}
                        />
                        <p className="text-meta text-muted-foreground">
                            {withoutReceipt
                                ? 'Se guarda en «Por enviar» con «Falta comprobante». No entra en un reembolso hasta que le agregue la foto o la factura.'
                                : 'Se guarda al momento en «Por enviar».'}
                        </p>
                    </>
                )}
            </PortalReceiptSheet>
        </section>
    );
}
