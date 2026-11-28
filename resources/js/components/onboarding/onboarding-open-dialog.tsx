import Combobox from '@/components/humetria/combobox';
import FormDialog from '@/components/humetria/form-dialog';
import InputError from '@/components/humetria/input-error';
import { Label } from '@/components/ui/label';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { serverSource } from '@/lib/server-options';
import { employees } from '@/routes/tenant/onboarding';
import { store } from '@/routes/tenant/onboarding/files';

/**
 * «Abrir expediente a mano»: for someone whose file did not open on its own (a person of a union's roster, without a
 * center). Whoever already has one in progress is taken to it.
 */
export default function OnboardingOpenDialog({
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
            title="Abrir expediente a mano"
            description="El expediente se abre solo al dar de alta a alguien en un centro de trabajo. Ábrelo aquí para quien no tiene centro."
            form={store.form(tenantSlug)}
            submit="Abrir expediente"
        >
            {(errors) => (
                <div className="grid gap-2">
                    <Label htmlFor="onboarding-employee">Persona</Label>
                    <Combobox
                        id="onboarding-employee"
                        name="employee_id"
                        source={serverSource(employees.url(tenantSlug))}
                        placeholder="Busca por nombre o número"
                        invalid={errors['employee_id'] !== undefined}
                    />
                    <InputError message={errors['employee_id']} />
                </div>
            )}
        </FormDialog>
    );
}
