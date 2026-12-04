import FormDialog from '@/components/humetria/form-dialog';
import InputError from '@/components/humetria/input-error';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { firstName } from '@/lib/attendance/correction-effects';
import { resolve } from '@/routes/tenant/attendance/corrections';
import type { CorrectionDetail } from '@/types';

/** «Rechazar»: the note the person reads in «Mi semana», which the server asks for. Her record does not change. */
export default function CorrectionRejectDialog({
    detail,
    open,
    onOpenChange,
}: {
    detail: CorrectionDetail;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const tenantSlug = useTenantSlug();
    const first = firstName(detail.person.name);

    return (
        <FormDialog
            open={open}
            onOpenChange={onOpenChange}
            title={`Rechazar la solicitud de ${first}`}
            description={`Su registro no cambia. ${first} verá tu nota en «Mi semana» y podrá pedirla de nuevo.`}
            form={resolve.form({ tenant: tenantSlug })}
            submit="Rechazar solicitud"
            // It is resolved once and cannot be undone (DESIGN.md, «Destructive»), like revoking a screen.
            tone="destructive"
        >
            {(errors) => (
                <div className="grid gap-2">
                    <input
                        type="hidden"
                        name="decisions[0][id]"
                        value={detail.id}
                    />
                    <input
                        type="hidden"
                        name="decisions[0][approve]"
                        value="0"
                    />
                    <Label htmlFor="correction-note">Nota para {first}</Label>
                    <Textarea
                        id="correction-note"
                        name="note"
                        rows={3}
                        aria-invalid={
                            errors['note'] === undefined ? undefined : true
                        }
                        placeholder="Por ejemplo: La cámara de la entrada lo muestra llegando a otra hora. La próxima vez avise a su supervisor el mismo día."
                    />
                    <InputError message={errors['note']} />
                </div>
            )}
        </FormDialog>
    );
}
