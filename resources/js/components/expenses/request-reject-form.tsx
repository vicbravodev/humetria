import FormDialog from '@/components/humetria/form-dialog';
import InputError from '@/components/humetria/input-error';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { reject } from '@/routes/tenant/expenses/requests';

/** The reason accounting writes when it rejects a whole advance: the person reads it. */
export default function RequestRejectForm({
    requestId,
    name,
    open,
    onOpenChange,
}: {
    requestId: string;
    name: string;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const tenantSlug = useTenantSlug();

    return (
        <FormDialog
            open={open}
            onOpenChange={onOpenChange}
            title="Rechazar anticipo"
            description={`${name} leerá el motivo que escribas.`}
            form={reject.form({
                tenant: tenantSlug,
                expenseRequest: requestId,
            })}
            submit="Rechazar anticipo"
            tone="destructive"
        >
            {(errors) => (
                <div className="grid gap-2">
                    <Label htmlFor={`reject-${requestId}`}>
                        Motivo del rechazo
                    </Label>
                    <Textarea
                        id={`reject-${requestId}`}
                        name="reason"
                        rows={3}
                        maxLength={500}
                        aria-invalid={
                            errors['reason'] === undefined ? undefined : true
                        }
                    />
                    <InputError message={errors['reason']} />
                </div>
            )}
        </FormDialog>
    );
}
