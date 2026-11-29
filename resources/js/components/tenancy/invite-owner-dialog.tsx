import FormDialog from '@/components/humetria/form-dialog';
import TenantField from '@/components/tenancy/tenant-field';
import { ownerAction } from '@/lib/tenant-status';
import { store } from '@/routes/companies/invitations';
import type { TenantRow } from '@/types';

/** Invites the person who will own the company, or replaces the owner it has. */
export default function InviteOwnerDialog({
    tenant,
    open,
    onOpenChange,
}: {
    tenant: TenantRow;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const label = ownerAction(tenant.owner);

    return (
        <FormDialog
            open={open}
            onOpenChange={onOpenChange}
            title={label}
            description={
                <>
                    Le enviamos un correo con un enlace, válido por 7 días, para
                    que entre a {tenant.trade_name}.
                    {tenant.owner !== null && (
                        <>
                            {' '}
                            Cuando acepte, {tenant.owner.name} dejará de tener
                            acceso a {tenant.trade_name}.
                        </>
                    )}
                </>
            }
            form={store.form(tenant.id)}
            submit="Enviar invitación"
        >
            {(errors) => (
                <div className="grid gap-4">
                    <TenantField
                        name="name"
                        defaultValue={tenant.demo_contact?.name}
                        label="Nombre"
                        required
                        maxLength={255}
                        autoComplete="off"
                        error={errors['name']}
                    />
                    <TenantField
                        type="email"
                        name="email"
                        defaultValue={tenant.demo_contact?.email}
                        label="Correo electrónico"
                        required
                        maxLength={255}
                        autoComplete="off"
                        error={errors['email']}
                    />
                </div>
            )}
        </FormDialog>
    );
}
