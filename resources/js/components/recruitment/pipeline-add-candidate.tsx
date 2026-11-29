import { Plus } from 'lucide-react';
import { useState } from 'react';
import Combobox from '@/components/humetria/combobox';
import FileDropZone from '@/components/humetria/file-drop-zone';
import FormSheet from '@/components/humetria/form-sheet';
import InputError from '@/components/humetria/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { SheetTrigger } from '@/components/ui/sheet';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import type { Option } from '@/lib/option-search';
import { store } from '@/routes/tenant/recruitment/applications';

const FIELDS: {
    name: string;
    label: string;
    type: string;
    optional?: boolean;
}[] = [
    { name: 'name', label: 'Nombre', type: 'text' },
    { name: 'email', label: 'Correo', type: 'email' },
    { name: 'mobile', label: 'Celular', type: 'tel', optional: true },
];

/**
 * «Agregar candidato»: someone who came by a referral, a job fair or an email, into the first stage with where they came
 * from and their CV if RH has it. Never their age, sex, marital status, photo or health.
 */
export default function PipelineAddCandidate({
    vacancyId,
    sources,
}: {
    vacancyId: string;
    sources: Option[];
}) {
    const tenantSlug = useTenantSlug();
    const [open, setOpen] = useState(false);

    return (
        <FormSheet
            open={open}
            onOpenChange={setOpen}
            title="Agregar candidato"
            description="Entra a la primera etapa del proceso. Le escribimos por correo con el aviso de privacidad y su enlace personal; la IA no revisa su CV antes de eso."
            form={store.form({ tenant: tenantSlug, vacancy: vacancyId })}
            submit="Agregar"
            trigger={
                <SheetTrigger asChild>
                    <Button className="max-sm:h-11 max-sm:flex-1">
                        <Plus aria-hidden />
                        Agregar candidato
                    </Button>
                </SheetTrigger>
            }
        >
            {(errors) => (
                <div className="grid gap-5">
                    <InputError message={errors['vacancy']} />
                    {FIELDS.map((field) => (
                        <div key={field.name} className="grid gap-2">
                            <Label
                                htmlFor={`candidate-${field.name}`}
                                optional={field.optional === true}
                            >
                                {field.label}
                            </Label>
                            <Input
                                id={`candidate-${field.name}`}
                                name={field.name}
                                type={field.type}
                                autoComplete="off"
                                aria-invalid={
                                    errors[field.name] === undefined
                                        ? undefined
                                        : true
                                }
                            />
                            <InputError message={errors[field.name]} />
                        </div>
                    ))}
                    <div className="grid gap-2">
                        <Label htmlFor="candidate-source">De dónde llegó</Label>
                        <Combobox
                            id="candidate-source"
                            name="source_id"
                            source={{ options: sources }}
                            placeholder="Elige la fuente"
                            invalid={errors['source_id'] !== undefined}
                        />
                        <InputError message={errors['source_id']} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="candidate-cv" optional>
                            CV
                        </Label>
                        <FileDropZone
                            id="candidate-cv"
                            name="cv"
                            title="Arrastra su CV o haz clic para elegirlo"
                            hint="PDF o Word, hasta 10 MB"
                            accept=".pdf,.docx,application/pdf,application/vnd.openxmlformats-officedocument.wordprocessingml.document"
                            invalid={errors['cv'] !== undefined}
                        />
                        <InputError message={errors['cv']} />
                    </div>
                </div>
            )}
        </FormSheet>
    );
}
