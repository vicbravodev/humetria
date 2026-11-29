import { useState } from 'react';
import ChoiceField from '@/components/humetria/choice-field';
import FormDialog from '@/components/humetria/form-dialog';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { pesosWithCode } from '@/lib/expenses/pesos';
import { overdue } from '@/routes/tenant/expenses/requests';
import type { ExpenseRequestDetail } from '@/types';

type Resolution = 'returned' | 'payroll' | 'income';

const RESOLUTIONS: { value: Resolution; label: string }[] = [
    { value: 'returned', label: 'Devolvió lo que no comprobó' },
    { value: 'payroll', label: 'Descuento por nómina' },
    { value: 'income', label: 'Se trata como ingreso de la persona' },
];

/** Accounting records what was done about an advance not proven by its day: it is settled. The platform moves no money. */
export default function RequestResolveOverdue({
    request,
}: {
    request: ExpenseRequestDetail;
}) {
    const tenantSlug = useTenantSlug();
    const [open, setOpen] = useState(false);
    const [resolution, setResolution] = useState<Resolution | null>(null);

    return (
        <>
            <Button
                type="button"
                onClick={() => setOpen(true)}
                className="max-sm:h-11 max-sm:w-full"
            >
                Resolver vencido
            </Button>
            <FormDialog
                open={open}
                onOpenChange={setOpen}
                title="Resolver anticipo vencido"
                description={`${request.name} no comprobó a tiempo su anticipo de ${pesosWithCode(request.released ?? request.amount)}. Registra qué se hizo; la plataforma no mueve dinero.`}
                form={overdue.form({
                    tenant: tenantSlug,
                    expenseRequest: request.id,
                })}
                submit="Registrar y liquidar"
                blocked={resolution === null}
            >
                {(errors) => (
                    <ChoiceField
                        name="resolution"
                        legend="¿Cómo se resolvió?"
                        options={RESOLUTIONS}
                        value={resolution}
                        onChange={setResolution}
                        error={errors['resolution']}
                    />
                )}
            </FormDialog>
        </>
    );
}
