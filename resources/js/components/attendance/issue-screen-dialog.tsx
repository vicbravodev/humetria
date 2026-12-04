import { Plus } from 'lucide-react';
import { useState } from 'react';
import ScreenNameField from '@/components/attendance/screen-name-field';
import ScreenPunchField from '@/components/attendance/screen-punch-field';
import FormDialog from '@/components/humetria/form-dialog';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { store } from '@/routes/tenant/attendance/kiosks';

/**
 * «Emitir pantalla»: a name first, to tell it apart in the list and when revoking it; once issued, the page shows how to
 * take it to the tablet (KioskHandoffDialog). Outlined: the center's page has its own primary.
 */
export default function IssueScreenDialog({ centerId }: { centerId: string }) {
    const tenantSlug = useTenantSlug();
    const [open, setOpen] = useState(false);

    return (
        <FormDialog
            open={open}
            onOpenChange={setOpen}
            trigger={
                <Button variant="outline" data-tour="attendance-issue-kiosk">
                    <Plus aria-hidden />
                    Emitir pantalla
                </Button>
            }
            title="Emitir una pantalla del QR"
            description="Ponle un nombre para reconocerla en la lista y al revocarla. Después te damos cómo abrirla en la tableta."
            form={store.form(tenantSlug)}
            submit="Emitir pantalla"
        >
            {(errors) => (
                <>
                    <input
                        type="hidden"
                        name="work_center_id"
                        value={centerId}
                    />
                    <ScreenNameField error={errors['name']} />
                    <ScreenPunchField />
                </>
            )}
        </FormDialog>
    );
}
