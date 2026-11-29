import { useState } from 'react';
import FormDialog from '@/components/humetria/form-dialog';
import InputError from '@/components/humetria/input-error';
import PillChoice from '@/components/humetria/pill-choice';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import {
    store,
    update,
} from '@/routes/tenant/onboarding/settings/requirements';
import type { DocumentRequirementRow } from '@/types';

const YES_NO: { value: '1' | '0'; label: string }[] = [
    { value: '1', label: 'Sí' },
    { value: '0', label: 'No' },
];

/** A document of the catalog: a new one, or the one being changed (its name, whether it is required, whether it is still asked). */
export default function RequirementDialog({
    requirement,
    open,
    onOpenChange,
}: {
    /** The one being changed; null for a new one. */
    requirement: DocumentRequirementRow | null;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const tenantSlug = useTenantSlug();
    const [required, setRequired] = useState<'1' | '0'>(
        requirement === null || requirement.required ? '1' : '0',
    );
    const [active, setActive] = useState<'1' | '0'>(
        requirement === null || requirement.active ? '1' : '0',
    );
    const id = `requirement-name-${requirement?.id ?? 'new'}`;

    return (
        <FormDialog
            open={open}
            onOpenChange={onOpenChange}
            title={
                requirement === null ? 'Nuevo documento' : 'Editar documento'
            }
            description="Se pide en los expedientes que se abran desde hoy; los que ya están abiertos no cambian."
            form={
                requirement === null
                    ? store.form(tenantSlug)
                    : update.form({
                          tenant: tenantSlug,
                          requirement: requirement.id,
                      })
            }
            submit="Guardar"
        >
            {(errors) => (
                <>
                    <div className="grid gap-2">
                        <Label htmlFor={id}>Nombre</Label>
                        <Input
                            id={id}
                            name="name"
                            maxLength={120}
                            defaultValue={requirement?.name}
                            aria-invalid={
                                errors['name'] !== undefined || undefined
                            }
                        />
                        <InputError message={errors['name']} />
                    </div>
                    <PillChoice
                        name="required"
                        legend="¿Es obligatorio para completar el expediente?"
                        options={YES_NO}
                        value={required}
                        onChange={setRequired}
                    />
                    {requirement !== null && (
                        <PillChoice
                            name="active"
                            legend="¿Se sigue pidiendo?"
                            options={YES_NO}
                            value={active}
                            onChange={setActive}
                        />
                    )}
                </>
            )}
        </FormDialog>
    );
}
