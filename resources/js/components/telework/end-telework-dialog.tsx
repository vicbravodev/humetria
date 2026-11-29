import { UserMinus } from 'lucide-react';
import { useState } from 'react';
import FormSheet from '@/components/humetria/form-sheet';
import InputError from '@/components/humetria/input-error';
import EndTeleworkFields from '@/components/telework/end-telework-fields';
import { Button } from '@/components/ui/button';
import { SheetTrigger } from '@/components/ui/sheet';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { end } from '@/routes/tenant/telework/teleworkers';
import type { TeleworkerSummary } from '@/types';

/** Ends a period with a reason, the day and an optional note, from the side panel. Nothing is deleted: it stays in the history. */
export default function EndTeleworkDialog({
    teleworker,
}: {
    teleworker: TeleworkerSummary;
}) {
    const tenantSlug = useTenantSlug();
    const [open, setOpen] = useState(false);

    return (
        <FormSheet
            open={open}
            onOpenChange={setOpen}
            title={`¿Terminar el teletrabajo de ${teleworker.name}?`}
            description="Queda en el historial del padrón con su fecha y motivo; no se borra nada."
            form={end.form({ tenant: tenantSlug, teleworker: teleworker.id })}
            submit="Confirmar y terminar"
            tone="destructive"
            trigger={
                <SheetTrigger asChild>
                    <Button variant="outline">
                        <UserMinus aria-hidden />
                        Terminar teletrabajo
                    </Button>
                </SheetTrigger>
            }
        >
            {(errors) => (
                <>
                    <EndTeleworkFields
                        teleworker={teleworker}
                        errors={errors}
                    />
                    <InputError message={errors['teleworker']} />
                </>
            )}
        </FormSheet>
    );
}
