import PolicyCapsFields from '@/components/expenses/policy-caps-fields';
import PolicyNoInvoiceFields from '@/components/expenses/policy-no-invoice-fields';
import PolicyTargetFields from '@/components/expenses/policy-target-fields';
import FormSheet from '@/components/humetria/form-sheet';
import InputError from '@/components/humetria/input-error';
import SwitchField from '@/components/humetria/switch-field';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { store, update } from '@/routes/tenant/expenses/policies';
import type { ExpensePolicyCategory, ExpensePolicyRow } from '@/types';

/**
 * A policy of expenses: a new one or the one being changed, with whom it goes to and its caps in pesos. Going over a cap
 * does not block: the line is marked and whoever approves sees it.
 */
export default function PolicySheet({
    open,
    onOpenChange,
    policy,
    categories,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    /** The policy being changed; null for a new one. */
    policy: ExpensePolicyRow | null;
    categories: ExpensePolicyCategory[];
}) {
    const tenantSlug = useTenantSlug();

    return (
        <FormSheet
            open={open}
            onOpenChange={onOpenChange}
            title={policy === null ? 'Nueva política' : 'Cambiar la política'}
            description="Pasarse de un tope no bloquea: la partida se marca y quien aprueba lo ve. Gana la política más específica: nivel de puesto, luego grupo, luego toda la empresa."
            form={
                policy === null
                    ? store.form(tenantSlug)
                    : update.form({ tenant: tenantSlug, policy: policy.id })
            }
            submit="Guardar"
        >
            {(errors) => (
                <div className="grid gap-5">
                    <div className="grid gap-2">
                        <Label htmlFor="policy-name">Nombre</Label>
                        <Input
                            id="policy-name"
                            name="name"
                            maxLength={80}
                            defaultValue={policy?.name}
                            aria-invalid={
                                errors['name'] !== undefined || undefined
                            }
                        />
                        <InputError message={errors['name']} />
                    </div>
                    <PolicyTargetFields policy={policy} errors={errors} />
                    <PolicyNoInvoiceFields policy={policy} errors={errors} />
                    <PolicyCapsFields
                        policy={policy}
                        categories={categories}
                        errors={errors}
                    />
                    <SwitchField
                        id="policy-accept-up-to-cap"
                        name="accept_up_to_cap"
                        label="Al pasar el tope, permitir aceptar hasta el tope"
                        hint="Contabilidad puede aceptar un comprobante que se pasa por el monto del tope: la diferencia la cubre la persona. Apagado, solo se acepta completo o se rechaza."
                        defaultChecked={policy?.acceptUpToCap ?? true}
                    />
                </div>
            )}
        </FormSheet>
    );
}
