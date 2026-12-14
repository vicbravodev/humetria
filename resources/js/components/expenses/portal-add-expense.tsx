import { Camera, FileText } from 'lucide-react';
import { useState } from 'react';
import PortalPaidWithField from '@/components/expenses/portal-paid-with-field';
import PortalReceiptSheet from '@/components/expenses/portal-receipt-sheet';
import PortalSpentLineFields from '@/components/expenses/portal-spent-line-fields';
import FileDropZone from '@/components/humetria/file-drop-zone';
import GroupHeading from '@/components/humetria/group-heading';
import { Button } from '@/components/ui/button';
import { usePortalReceipt } from '@/hooks/use-portal-receipt';
import { paidWithPolicy } from '@/lib/expenses/paid-with';
import { store } from '@/routes/portal/expenses/lines';
import type { ExpenseOption, ExpensePaidWith, PortalPolicy } from '@/types';

/**
 * «Agregar gasto» of an advance being proven (lienzo PortalComprobar): the camera first, straight to the back of the phone,
 * or the invoice from the phone's files; either opens the sheet with it ready, to say how it was paid (C-27), how much, of
 * what and which day. What the company wallet paid is never held to the caps without invoice. It may go without its receipt
 * yet («Falta comprobante»): then why it goes past the policy is asked when the proof is sent (P14).
 */
export default function PortalAddExpense({
    slug,
    requestId,
    today,
    categories,
    policy,
}: {
    slug: string;
    requestId: string;
    today: string;
    categories: ExpenseOption[];
    policy: PortalPolicy;
}) {
    const receipt = usePortalReceipt();
    const [paidWith, setPaidWith] = useState<ExpensePaidWith>('own');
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
                description="Lo que gastó del anticipo, con su factura o su ticket."
                form={store.form({ tenant: slug, request: requestId })}
                submit={
                    withoutReceipt ? 'Agregar sin comprobante' : 'Agregar gasto'
                }
                receipt={receipt}
            >
                {(errors) => (
                    <>
                        <PortalPaidWithField
                            value={paidWith}
                            onChange={setPaidWith}
                            error={errors['lines.0.paid_with']}
                        />
                        <PortalSpentLineFields
                            categories={categories}
                            today={today}
                            receipt={{
                                invoiced: receipt.invoiced,
                                policy: paidWithPolicy(policy, paidWith),
                            }}
                            errors={errors}
                            asksWhy={!withoutReceipt}
                        />
                        {withoutReceipt && (
                            <p className="text-meta text-muted-foreground">
                                Queda con «Falta comprobante». Agréguelo antes
                                de enviar la comprobación.
                            </p>
                        )}
                    </>
                )}
            </PortalReceiptSheet>
        </section>
    );
}
