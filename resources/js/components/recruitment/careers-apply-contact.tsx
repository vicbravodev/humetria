import FileDropZone from '@/components/humetria/file-drop-zone';
import InputError from '@/components/humetria/input-error';
import PhoneInput from '@/components/humetria/phone-input';
import { Input } from '@/components/ui/input';
import type { ApplyErrors } from '@/hooks/use-careers-apply';
import { Label } from '@/components/ui/label';

/** Who applies and their CV: the only personal data the form asks. */
export default function CareersApplyContact({
    errors,
}: {
    errors: ApplyErrors;
}) {
    return (
        <>
            <div className="flex flex-col gap-2">
                <Label htmlFor="name">Nombre completo</Label>
                <Input
                    id="name"
                    name="name"
                    autoComplete="name"
                    required
                    aria-invalid={errors.name !== undefined}
                    className="h-12 text-base"
                />
                <InputError message={errors.name} />
            </div>
            <div className="flex flex-col gap-2">
                <Label htmlFor="email">Correo</Label>
                <Input
                    id="email"
                    name="email"
                    type="email"
                    autoComplete="email"
                    required
                    aria-describedby="email-hint"
                    aria-invalid={errors.email !== undefined}
                    className="h-12 text-base"
                />
                <InputError message={errors.email} />
                <span
                    id="email-hint"
                    className="text-base text-muted-foreground"
                >
                    Ahí le llega un enlace para seguir su postulación.
                </span>
            </div>
            <div className="flex flex-col gap-2">
                <Label htmlFor="mobile">Celular</Label>
                <PhoneInput
                    id="mobile"
                    name="mobile"
                    autoComplete="tel"
                    invalid={errors.mobile !== undefined}
                    className="h-12"
                />
                <InputError message={errors.mobile} />
            </div>
            <div className="flex flex-col gap-2">
                <p className="text-base font-medium">Su CV</p>
                <FileDropZone
                    id="cv"
                    name="cv"
                    accept=".pdf,.docx,application/pdf"
                    title="Suba su CV"
                    hint="PDF o Word de hasta 10 MB."
                    invalid={errors.cv !== undefined}
                />
                <InputError message={errors.cv} />
            </div>
        </>
    );
}
