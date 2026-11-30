import DatePicker from '@/components/humetria/date-picker';
import FormDialog from '@/components/humetria/form-dialog';
import InputError from '@/components/humetria/input-error';
import { Label } from '@/components/ui/label';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { nextDay } from '@/lib/surveys/application-text';
import { extend } from '@/routes/tenant/surveys/applications';

/** «Extender cierre»: a later last day for an application that takes answers or waits to open. It never reopens. */
export default function ExtendDialog({
    surveyId,
    applicationId,
    closesOn,
    open,
    onOpenChange,
}: {
    surveyId: string;
    applicationId: string;
    closesOn: string;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const tenantSlug = useTenantSlug();
    const first = nextDay(closesOn);

    return (
        <FormDialog
            open={open}
            onOpenChange={onOpenChange}
            title="Extender cierre"
            description="La aplicación sigue tomando respuestas hasta las 23:59 del nuevo último día, hora del centro de México."
            form={extend.form([tenantSlug, surveyId, applicationId])}
            submit="Guardar fecha"
        >
            {(errors) => (
                <div className="grid gap-2">
                    <Label htmlFor="extend-closes-on">¿Hasta qué día?</Label>
                    <DatePicker
                        id="extend-closes-on"
                        name="closes_on"
                        defaultValue={first}
                        min={first}
                        required
                        invalid={errors['closes_on'] !== undefined}
                    />
                    <InputError
                        message={errors['closes_on'] ?? errors['status']}
                    />
                </div>
            )}
        </FormDialog>
    );
}
