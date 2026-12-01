import { Send } from 'lucide-react';
import { useState } from 'react';
import DatePicker from '@/components/humetria/date-picker';
import FormSheet from '@/components/humetria/form-sheet';
import InputError from '@/components/humetria/input-error';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { SheetTrigger } from '@/components/ui/sheet';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { launch } from '@/routes/tenant/seating/survey';

/** Launches the survey for everyone in the center, from the side panel: HR only decides the last day people can answer. */
export default function SurveyLaunchForm({
    workCenterId,
    firstClosesOn,
}: {
    workCenterId: string;
    /** The calendar offers no day before it: the server's tomorrow, not the browser's. */
    firstClosesOn: string;
}) {
    const tenantSlug = useTenantSlug();
    const [open, setOpen] = useState(false);

    return (
        <FormSheet
            open={open}
            onOpenChange={setOpen}
            title="Lanzar la encuesta"
            description="Se invita a todas las personas activas del centro. Las respuestas son anónimas."
            form={launch.form([tenantSlug, workCenterId])}
            submit="Lanzar la encuesta"
            trigger={
                <SheetTrigger asChild>
                    <Button>
                        <Send aria-hidden />
                        Lanzar la encuesta
                    </Button>
                </SheetTrigger>
            }
        >
            {(errors) => (
                <>
                    <div className="grid gap-2">
                        <Label htmlFor="survey-closes-on">
                            Último día para contestar
                        </Label>
                        <DatePicker
                            id="survey-closes-on"
                            name="closes_on"
                            min={firstClosesOn}
                            invalid={errors['closes_on'] !== undefined}
                        />
                        <InputError message={errors['closes_on']} />
                    </div>
                    {/* Why the survey cannot go out (a center with nobody to ask, one already open) is said here, not lost. */}
                    <InputError message={errors['work_center_id']} />
                </>
            )}
        </FormSheet>
    );
}
