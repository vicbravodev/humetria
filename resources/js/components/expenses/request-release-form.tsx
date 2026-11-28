import FormDialog from '@/components/humetria/form-dialog';
import InputError from '@/components/humetria/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { pesosText } from '@/lib/expenses/pesos';
import { release } from '@/routes/tenant/expenses/requests';
import type { ExpenseRequestDetail } from '@/types';

/** How much accounting gives of an advance: all that was approved unless it types less; that is what is to be proven. */
export default function RequestReleaseForm({
    request,
    open,
    onOpenChange,
}: {
    request: ExpenseRequestDetail;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const tenantSlug = useTenantSlug();
    const id = `release-${request.id}`;

    return (
        <FormDialog
            open={open}
            onOpenChange={onOpenChange}
            title={`Liberar el anticipo de ${request.name}`}
            description="Registra cuánto se le entregó; tendrá que comprobar eso. La plataforma no mueve dinero."
            form={release.form({
                tenant: tenantSlug,
                expenseRequest: request.id,
            })}
            submit="Sí, liberar"
        >
            {(errors) => (
                <div className="grid gap-2">
                    <Label htmlFor={id}>Monto entregado (pesos)</Label>
                    <Input
                        id={id}
                        name="amount"
                        inputMode="decimal"
                        defaultValue={request.amount}
                        aria-describedby={`${id}-hint`}
                        aria-invalid={
                            errors['amount'] === undefined ? undefined : true
                        }
                    />
                    <p
                        id={`${id}-hint`}
                        className="text-caption text-muted-foreground"
                    >
                        Aprobado: {pesosText(request.amount)}. Puedes entregar
                        menos, nunca más.
                    </p>
                    <InputError message={errors['amount']} />
                </div>
            )}
        </FormDialog>
    );
}
