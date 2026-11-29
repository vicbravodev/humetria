import Combobox from '@/components/humetria/combobox';
import FormDialog from '@/components/humetria/form-dialog';
import InputError from '@/components/humetria/input-error';
import { Label } from '@/components/ui/label';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { serverSource } from '@/lib/server-options';
import {
    employees,
    store,
} from '@/routes/tenant/recruitment/settings/hiring-managers';

/** «Marcar a un jefe»: a person who works in the company today and has no mark yet, searched by name. */
export default function SettingsHiringDialog({
    open,
    onOpenChange,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const tenantSlug = useTenantSlug();

    return (
        <FormDialog
            open={open}
            onOpenChange={onOpenChange}
            title="Marcar a un jefe que contrata"
            description="Verá «Contratación» en su portal: pide plazas, ve a los candidatos de sus vacantes y da su evaluación."
            form={store.form(tenantSlug)}
            submit="Marcar"
        >
            {(errors) => (
                <div className="grid gap-2">
                    <Label htmlFor="hiring-employee">Persona</Label>
                    <Combobox
                        id="hiring-employee"
                        name="employee_id"
                        source={serverSource(employees.url(tenantSlug))}
                        placeholder="Busca por nombre"
                        invalid={errors['employee_id'] !== undefined}
                    />
                    <InputError message={errors['employee_id']} />
                </div>
            )}
        </FormDialog>
    );
}
