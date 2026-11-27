import PortalLineField from '@/components/expenses/portal-line-field';
import FormDialog from '@/components/humetria/form-dialog';
import InputError from '@/components/humetria/input-error';
import { store } from '@/routes/portal/expenses/lines';
import type { ExpenseOption } from '@/types';

/** «Agregar gasto»: one thing the person spent of their advance, with its day and its receipt, as a line of a reimbursement. */
export default function PortalProofDialog({
    slug,
    requestId,
    today,
    categories,
    open,
    onOpenChange,
}: {
    slug: string;
    requestId: string;
    today: string;
    categories: ExpenseOption[];
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    return (
        <FormDialog
            open={open}
            onOpenChange={onOpenChange}
            title="Agregar gasto"
            description="Lo que gastó del anticipo, con su factura o su ticket."
            form={store.form({ tenant: slug, request: requestId })}
            submit="Agregar gasto"
        >
            {(errors) => (
                <>
                    <PortalLineField
                        index={0}
                        spentBy={today}
                        categories={categories}
                        errors={errors}
                    />
                    <InputError
                        message={errors['lines'] ?? errors['request']}
                    />
                </>
            )}
        </FormDialog>
    );
}
