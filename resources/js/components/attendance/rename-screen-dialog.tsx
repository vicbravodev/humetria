import ScreenNameField from '@/components/attendance/screen-name-field';
import FormDialog from '@/components/humetria/form-dialog';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { update } from '@/routes/tenant/attendance/kiosks';
import type { KioskScreen } from '@/types';

/** Another name for a QR screen: the tablet keeps showing the code. Opened from the row's menu. */
export default function RenameScreenDialog({
    screen,
    open,
    onOpenChange,
}: {
    screen: KioskScreen;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const tenantSlug = useTenantSlug();

    return (
        <FormDialog
            open={open}
            onOpenChange={onOpenChange}
            title={`Renombrar «${screen.name}»`}
            description="La tableta sigue funcionando; solo cambia cómo se llama aquí y en la pantalla."
            form={update.form({ tenant: tenantSlug, kiosk: screen.id })}
            submit="Guardar nombre"
        >
            {(errors) => (
                <ScreenNameField
                    defaultValue={screen.name}
                    error={errors['name']}
                />
            )}
        </FormDialog>
    );
}
