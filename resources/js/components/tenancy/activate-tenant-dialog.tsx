import DatePicker from '@/components/humetria/date-picker';
import FormDialog from '@/components/humetria/form-dialog';
import InputError from '@/components/humetria/input-error';
import { Label } from '@/components/ui/label';
import { activationCopy } from '@/lib/tenant-status';
import { activate } from '@/routes/companies';
import type { TenantRow } from '@/types';

/**
 * Activates a company, reactivates it when it is blocked, or moves the end date of an active one, until the day the person picks.
 * `minDate` (tomorrow in Mexico City time) comes from the server, so the browser does no timezone math.
 */
export default function ActivateTenantDialog({
    tenant,
    minDate,
    open,
    onOpenChange,
}: {
    tenant: TenantRow;
    minDate: string;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const copy = activationCopy(tenant.status);
    const current =
        tenant.active_until !== null && tenant.active_until >= minDate
            ? tenant.active_until
            : undefined;

    return (
        <FormDialog
            open={open}
            onOpenChange={onOpenChange}
            title={copy.title}
            description={`Elige el último día que ${tenant.trade_name} tendrá acceso.`}
            form={activate.form(tenant.id)}
            submit={copy.submit}
        >
            {(errors) => (
                <div className="grid gap-2">
                    <Label htmlFor="tenant-active_until">Activa hasta</Label>
                    <DatePicker
                        id="tenant-active_until"
                        name="active_until"
                        min={minDate}
                        defaultValue={current}
                        invalid={errors['active_until'] !== undefined}
                        describedBy="tenant-active_until-error"
                    />
                    <InputError
                        id="tenant-active_until-error"
                        message={errors['active_until']}
                    />
                </div>
            )}
        </FormDialog>
    );
}
