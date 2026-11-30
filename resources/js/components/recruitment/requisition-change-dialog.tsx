import FormDialog from '@/components/humetria/form-dialog';
import InputError from '@/components/humetria/input-error';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { changes } from '@/routes/tenant/recruitment/requisitions';
import type { RequisitionRow } from '@/types';

/** «Pedir un cambio al jefe»: the requisition goes back to the manager's portal with what to change. */
export default function RequisitionChangeDialog({
    requisition,
    open,
    onOpenChange,
}: {
    requisition: RequisitionRow;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const tenantSlug = useTenantSlug();
    const id = `change-${requisition.id}`;

    return (
        <FormDialog
            open={open}
            onOpenChange={onOpenChange}
            title={`¿Qué debe cambiar en ${requisition.title}?`}
            description={`${requisition.requester} lo verá en su portal y la mandará de nuevo.`}
            form={changes.form({
                tenant: tenantSlug,
                requisition: requisition.id,
            })}
            submit="Pedir el cambio"
        >
            {(errors) => (
                <div className="grid gap-2">
                    <Label htmlFor={id}>Lo que debe cambiar</Label>
                    <Textarea
                        id={id}
                        name="note"
                        rows={3}
                        maxLength={500}
                        aria-invalid={
                            errors['note'] === undefined ? undefined : true
                        }
                    />
                    <InputError
                        message={errors['note'] ?? errors['requisition']}
                    />
                </div>
            )}
        </FormDialog>
    );
}
