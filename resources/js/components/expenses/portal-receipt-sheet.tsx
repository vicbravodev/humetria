import { Form } from '@inertiajs/react';
import type { ReactNode } from 'react';
import PortalReceiptChoice from '@/components/expenses/portal-receipt-choice';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { Spinner } from '@/components/ui/spinner';
import type { PortalReceipt } from '@/hooks/use-portal-receipt';
import type { RouteFormDefinition } from '@/wayfinder';

type Errors = Partial<Record<string, string>>;

/**
 * A receipt sent from the phone, in a sheet from the bottom (lienzo PortalSinFactura): with its invoice (the XML, and its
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
        <Sheet open={receipt.open} onOpenChange={receipt.setOpen}>
            <SheetContent
                side="bottom"
                // The sheet takes the focus itself: on its first choice it would read as chosen.
                onOpenAutoFocus={(event) => {
                    event.preventDefault();

                    if (event.currentTarget instanceof HTMLElement) {
                        event.currentTarget.focus();
                    }
                }}
                className="max-h-[92dvh] gap-0 rounded-t-2xl bg-popover"
            >
                <SheetHeader className="mx-auto w-full max-w-md pr-14">
                    <SheetTitle className="text-xl leading-7">
                        {title}
                    </SheetTitle>
                    <SheetDescription className="text-base">
                        {description}
                    </SheetDescription>
                </SheetHeader>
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
                                  [receipt.invoiced
                                      ? 'invoice_0'
                                      : 'receipt_0']: file,
                              };
                    }}
                    onSuccess={() => {
                        receipt.setPhoto(null);
                        receipt.setInvoice(null);
                        receipt.setOpen(false);
                    }}
                    className="flex min-h-0 flex-1 flex-col"
                >
                    {({ processing, errors }) => (
                        <>
                            <div className="mx-auto grid w-full max-w-md flex-1 content-start gap-5 overflow-y-auto px-4 pb-5">
                                <PortalReceiptChoice
                                    receipt={receipt}
                                    errors={errors}
                                />
                                {children?.(errors)}
                            </div>
                            <div className="border-t px-4 pt-3 pb-[max(1rem,env(safe-area-inset-bottom))]">
                                <Button
                                    type="submit"
                                    disabled={processing}
                                    className="mx-auto flex h-14 w-full max-w-md text-lg font-semibold"
                                >
                                    {processing && <Spinner />}
                                    {submit}
                                </Button>
                            </div>
                        </>
                    )}
                </Form>
            </SheetContent>
        </Sheet>
    );
}
