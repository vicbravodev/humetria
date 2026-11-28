import FormDialog from '@/components/humetria/form-dialog';
import InputError from '@/components/humetria/input-error';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { decide } from '@/routes/tenant/recruitment/requisitions';
import type { RequisitionRow } from '@/types';

/** Rejects a requisition with the reason the manager reads in their portal. */
export default function RequisitionRejectDialog({
    requisition,
    open,
    onOpenChange,
}: {
    requisition: RequisitionRow;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const tenantSlug = useTenantSlug();
    const id = `reject-${requisition.id}`;

    return (
        <FormDialog
            open={open}
            onOpenChange={onOpenChange}
            title={`¿Rechazar la requisición de ${requisition.title}?`}
            description={`${requisition.requester} la verá rechazada con el motivo que escribas.`}
            form={decide.form({
                tenant: tenantSlug,
                requisition: requisition.id,
            })}
            submit="Rechazar requisición"
            tone="destructive"
        >
            {(errors) => (
                <div className="grid gap-2">
                    <input type="hidden" name="decision" value="reject" />
                    <Label htmlFor={id}>Motivo</Label>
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
