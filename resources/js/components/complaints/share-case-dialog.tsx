import { UserPlus } from 'lucide-react';
import { useState } from 'react';
import Combobox from '@/components/humetria/combobox';
import FormDialog from '@/components/humetria/form-dialog';
import InputError from '@/components/humetria/input-error';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import type { Option } from '@/lib/option-search';
import { share } from '@/routes/tenant/complaints/cases';

/** Gives the case to another handler: only the ones the conflict leaves and who do not have it yet are offered. */
export default function ShareCaseDialog({
    caseId,
    candidates,
}: {
    caseId: string;
    candidates: Option[];
}) {
    const tenantSlug = useTenantSlug();
    const [open, setOpen] = useState(false);

    return (
        <>
            <Button
                variant="outline"
                disabled={candidates.length === 0}
                onClick={() => setOpen(true)}
            >
                <UserPlus aria-hidden />
                Compartir
            </Button>
            <FormDialog
                open={open}
                onOpenChange={setOpen}
                title="Compartir este caso"
                description="La persona que elijas podrá leerlo y quedará en el historial. Solo se ofrecen quienes atienden y no están en conflicto con esta queja."
                form={share.form({ tenant: tenantSlug, complaint: caseId })}
                submit="Compartir"
            >
                {(errors) => (
                    <div className="grid gap-2">
                        <Combobox
                            id="share-person"
                            name="user_id"
                            source={{ options: candidates }}
                            placeholder="Elige a la persona"
                            invalid={errors['user_id'] !== undefined}
                        />
                        <InputError message={errors['user_id']} />
                    </div>
                )}
            </FormDialog>
        </>
    );
}
