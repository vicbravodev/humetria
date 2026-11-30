import { Form } from '@inertiajs/react';
import type { ReactNode } from 'react';
import PortalReceiptChoice from '@/components/expenses/portal-receipt-choice';
import BottomSheet from '@/components/humetria/bottom-sheet';
import { Button } from '@/components/ui/button';
import type { PortalReceipt } from '@/hooks/use-portal-receipt';
import type { RouteFormDefinition } from '@/wayfinder';

type Errors = Partial<Record<string, string>>;

/**
 * A receipt sent from the phone, in a BottomSheet (lienzo PortalSinFactura): with its invoice (the XML, and its
 * PDF) or without one (the photo of the ticket, big at the top), what else the form asks (`children`), and its button
 * stuck to the foot where the thumb is. The file lives on the page (`receipt`): it may come from the camera before the sheet
 * opens, and goes as the first line's (`receipt_0`, or `invoice_0` for the XML).
 */
export default function PortalReceiptSheet({
    title,
    description,
    form,
    submit,
    receipt,
    children,
}: {
    title: string;
    description: string;
    form: RouteFormDefinition<'post'>;
    submit: string;
    receipt: PortalReceipt;
    children?: (errors: Errors) => ReactNode;
}) {
    return (
        <BottomSheet
            open={receipt.open}
            onOpenChange={receipt.setOpen}
            title={title}
            description={description}
        >
            <Form
                {...form}
                noValidate
                options={{ preserveScroll: true }}
                transform={(data) => {
                    const file = receipt.invoiced
                        ? receipt.invoice
                        : receipt.photo;

                    return file === null
                        ? data
                        : {
                              ...data,
                              [receipt.invoiced ? 'invoice_0' : 'receipt_0']:
                                  file,
                          };
                }}
                onSuccess={() => {
                    receipt.setPhoto(null);
                    receipt.setInvoice(null);
                    receipt.setOpen(false);
                }}
                className="flex flex-col"
            >
                {({ processing, errors }) => (
                    <>
                        <div className="grid content-start gap-5 pb-5">
                            <PortalReceiptChoice
                                receipt={receipt}
                                errors={errors}
                            />
                            {children?.(errors)}
                        </div>
                        <div className="sticky bottom-0 -mx-4 border-t bg-popover px-4 pt-3 pb-[max(1rem,env(safe-area-inset-bottom))]">
                            <Button
                                type="submit"
                                loading={processing}
                                className="h-14 w-full text-lg font-semibold"
                            >
                                {submit}
                            </Button>
                        </div>
                    </>
                )}
            </Form>
        </BottomSheet>
    );
}
