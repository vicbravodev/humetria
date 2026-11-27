import { Plus } from 'lucide-react';
import { useState } from 'react';
import DatePicker from '@/components/humetria/date-picker';
import FileDropZone from '@/components/humetria/file-drop-zone';
import FormSheet from '@/components/humetria/form-sheet';
import InputError from '@/components/humetria/input-error';
import SeatChoiceField from '@/components/seating/seat-choice-field';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { SheetTrigger } from '@/components/ui/sheet';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { CHOICE_CLASS } from '@/lib/seating/choice-class';
import { store } from '@/routes/tenant/seating/documents';
import type { SeatOption } from '@/types';

/** Uploads a PDF from the side panel: its kind, a title, its date, the incisos it covers and the file. */
export default function DocumentForm({
    workCenterId,
    kinds,
    incisos,
}: {
    workCenterId: string;
    kinds: SeatOption[];
    incisos: SeatOption[];
}) {
    const tenantSlug = useTenantSlug();
    const [open, setOpen] = useState(false);

    return (
        <FormSheet
            open={open}
            onOpenChange={setOpen}
            title="Guardar un documento"
            description="Solo PDF. Queda en el expediente del centro y nada se borra."
            form={store.form([tenantSlug, workCenterId])}
            submit="Guardar documento"
            trigger={
                <SheetTrigger asChild>
                    <Button>
                        <Plus aria-hidden />
                        Guardar documento
                    </Button>
                </SheetTrigger>
            }
        >
            {(errors) => (
                <>
                    <SeatChoiceField
                        name="kind"
                        legend="Tipo de documento"
                        options={kinds}
                        value={undefined}
                        error={errors['kind']}
                    />
                    <div className="grid gap-2">
                        <Label htmlFor="document-title">Título</Label>
                        <Input id="document-title" name="title" />
                        <InputError message={errors['title']} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="document-date">
                            Fecha del documento
                        </Label>
                        <DatePicker id="document-date" name="document_on" />
                        <InputError message={errors['document_on']} />
                    </div>
                    <fieldset className="grid gap-2">
                        <legend className="mb-1 font-medium">
                            Incisos de la Quinta que cubre
                        </legend>
                        {incisos.map((inciso) => (
                            <label key={inciso.value} className={CHOICE_CLASS}>
                                <input
                                    type="checkbox"
                                    name="incisos[]"
                                    value={inciso.value}
                                    className="size-5 shrink-0 accent-primary"
                                />
                                {inciso.label}
                            </label>
                        ))}
                        <InputError message={errors['incisos.0']} />
                    </fieldset>
                    <div className="grid gap-2">
                        <p className="font-medium">Archivo</p>
                        <FileDropZone
                            id="document-file"
                            name="file"
                            accept="application/pdf"
                            title="Arrastra el PDF aquí o elígelo"
                            hint="Un documento en PDF"
                            invalid={errors['file'] !== undefined}
                            describedBy="document-file-error"
                        />
                        <InputError
                            id="document-file-error"
                            message={errors['file']}
                        />
                    </div>
                </>
            )}
        </FormSheet>
    );
}
