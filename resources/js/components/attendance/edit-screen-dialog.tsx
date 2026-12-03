import ScreenNameField from '@/components/attendance/screen-name-field';
import ScreenPunchField from '@/components/attendance/screen-punch-field';
import FormDialog from '@/components/humetria/form-dialog';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { update } from '@/routes/tenant/attendance/kiosks';
import type { KioskScreen } from '@/types';

/**
 * A QR screen edited from the row's menu: another name, and whether it takes marks with a badge and a PIN (criterio 4.2). The
 * tablet keeps showing the code.
 */
export default function EditScreenDialog({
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
            title={`Editar «${screen.name}»`}
            description="La tableta sigue funcionando: cambia cómo se llama aquí y en la pantalla, y si ahí se marca con gafete y PIN."
            form={update.form({ tenant: tenantSlug, kiosk: screen.id })}
            submit="Guardar cambios"
        >
            {(errors) => (
                <>
                    <ScreenNameField
                        defaultValue={screen.name}
                        error={errors['name']}
                    />
                    <ScreenPunchField defaultChecked={screen.mayPunch} />
                </>
            )}
        </FormDialog>
    );
}
