import FormSheet from '@/components/humetria/form-sheet';
import TenantFormFields from '@/components/tenancy/tenant-form-fields';
import { update } from '@/routes/companies';
import type { TenantRow } from '@/types';

/** Corrects a company's data; opened from its row's menu. */
export default function EditTenantDialog({
    tenant,
    open,
    onOpenChange,
}: {
    tenant: TenantRow;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    return (
        <FormSheet
            open={open}
            onOpenChange={onOpenChange}
            title="Editar empresa"
            description={`Corrige los datos de ${tenant.trade_name}.`}
            form={update.form(tenant.id)}
            submit="Guardar"
        >
            {(errors) => <TenantFormFields errors={errors} tenant={tenant} />}
        </FormSheet>
    );
}
