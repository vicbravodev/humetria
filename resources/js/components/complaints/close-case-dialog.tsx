import { CircleCheck } from 'lucide-react';
import { useState } from 'react';
import FormDialog from '@/components/humetria/form-dialog';
import InputError from '@/components/humetria/input-error';
import OptionCardGroup from '@/components/humetria/option-card-group';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { close } from '@/routes/tenant/complaints/cases';
import type { CaseResolutionOption } from '@/types';

/** Closes the case with the resolution the handler classifies it under; the platform does not conclude whether there was violence. */
export default function CloseCaseDialog({
    caseId,
    resolutions,
}: {
    caseId: string;
    resolutions: CaseResolutionOption[];
}) {
    const tenantSlug = useTenantSlug();
    const [open, setOpen] = useState(false);

    return (
        <>
            <Button className="self-end" onClick={() => setOpen(true)}>
                <CircleCheck aria-hidden />
                Cerrar con una respuesta
            </Button>
            <FormDialog
                open={open}
                onOpenChange={setOpen}
                title="Cerrar el caso"
                description="Es tu clasificación, no una conclusión de Humetría. La persona verá la resolución en palabras generales y el contenido se conservará el tiempo que fijó la empresa."
                form={close.form({ tenant: tenantSlug, complaint: caseId })}
                submit="Cerrar y responder"
            >
                {(errors) => (
                    <>
                        <OptionCardGroup
                            name="resolution"
                            legend="Resolución"
                            options={resolutions}
                            error={errors['resolution']}
                        />
                        <div className="flex flex-col gap-2">
                            <Label htmlFor="case-answer">
                                Lo que le decimos a la persona
                            </Label>
                            <Textarea
                                id="case-answer"
                                name="body"
                                rows={4}
                                placeholder="Revisamos lo que nos contó y…"
                                aria-describedby="case-answer-hint"
                            />
                            <p
                                id="case-answer-hint"
                                className="text-sm text-muted-foreground"
                            >
                                Lo lee con su referencia y su clave antes de ver
                                que se cerró. Si lo dejas vacío, solo ve la
                                resolución.
                            </p>
                            <InputError message={errors['body']} />
                        </div>
                    </>
                )}
            </FormDialog>
        </>
    );
}
