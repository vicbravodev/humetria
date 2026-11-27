import FormSheet from '@/components/humetria/form-sheet';
import InputError from '@/components/humetria/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { store, update } from '@/routes/tenant/expenses/projects';
import type { ExpenseProjectRow } from '@/types';

/** A project or client a request may name: a new one or the one being renamed. */
export default function ProjectSheet({
    open,
    onOpenChange,
    project,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    /** The project being renamed; null for a new one. */
    project: ExpenseProjectRow | null;
}) {
    const tenantSlug = useTenantSlug();

    return (
        <FormSheet
            open={open}
            onOpenChange={onOpenChange}
            title={
                project === null
                    ? 'Nuevo proyecto o cliente'
                    : 'Cambiar el nombre'
            }
            description="Tu gente lo elige, si aplica, al pedir un anticipo o un reembolso."
            form={
                project === null
                    ? store.form(tenantSlug)
                    : update.form({ tenant: tenantSlug, project: project.id })
            }
            submit="Guardar"
        >
            {(errors) => (
                <div className="grid gap-2">
                    <Label htmlFor="project-name">Nombre</Label>
                    <Input
                        id="project-name"
                        name="name"
                        maxLength={120}
                        defaultValue={project?.name}
                        aria-invalid={errors['name'] !== undefined || undefined}
                    />
                    <InputError message={errors['name']} />
                </div>
            )}
        </FormSheet>
    );
}
