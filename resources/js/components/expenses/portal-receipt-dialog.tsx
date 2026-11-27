import { useState } from 'react';
import PortalReceiptField from '@/components/expenses/portal-receipt-field';
import FormDialog from '@/components/humetria/form-dialog';
import InputError from '@/components/humetria/input-error';
import { receipt } from '@/routes/portal/expenses/lines';
import type { PortalExpenseLine } from '@/types';

/** «Reemplazar comprobante»: the new receipt of a line accounting rejected, for it to be reviewed again. */
export default function PortalReceiptDialog({
    slug,
    requestId,
    line,
    open,
    onOpenChange,
}: {
    slug: string;
    requestId: string;
    line: PortalExpenseLine;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const [invoiced, setInvoiced] = useState(false);

    return (
        <FormDialog
            open={open}
            onOpenChange={onOpenChange}
            title={`Reemplazar comprobante de ${line.category}`}
            description="Contabilidad lo revisará de nuevo."
            form={receipt.form({
                tenant: slug,
                request: requestId,
                line: line.id,
            })}
            submit="Reemplazar"
        >
            {(errors) => (
                <>
                    <PortalReceiptField
                        index={0}
                        invoiced={invoiced}
                        onInvoicedChange={setInvoiced}
                        errors={errors}
                    />
                    <InputError message={errors['request']} />
                </>
            )}
        </FormDialog>
    );
}
