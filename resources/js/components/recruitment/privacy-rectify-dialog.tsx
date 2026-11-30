import FormDialog from '@/components/humetria/form-dialog';
import InputError from '@/components/humetria/input-error';
import PhoneInput from '@/components/humetria/phone-input';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { DataRequestRow } from '@/types';

/**
 * «Corregir datos» of a rectification (C-09): what the person asked, and their name and phone to correct. Saving answers
 * the request. The email is not corrected here: it is the key of their link.
 */
export default function PrivacyRectifyDialog({
    request,
    onClose,
}: {
    request: DataRequestRow;
    onClose: () => void;
}) {
    const to = request.email === null ? '' : ` a ${request.email}`;

    return (
        <FormDialog
            open
            onOpenChange={(open) => !open && onClose()}
            title={`Corregir datos de ${request.who}`}
            description={`Al guardar, la solicitud queda atendida y le escribimos${to} que corregiste sus datos.`}
            form={{ action: request.rectifyUrl ?? '', method: 'post' }}
            submit="Guardar y responder"
        >
            {(errors) => (
                <>
                    {request.details !== null && (
                        <div className="flex flex-col gap-1 rounded-lg bg-muted p-3">
                            <span className="text-caption text-muted-foreground uppercase">
                                Lo que pidió
                            </span>
                            <span className="text-sm">«{request.details}»</span>
                        </div>
                    )}
                    <div className="grid gap-2">
                        <Label htmlFor="rectify-name">Nombre</Label>
                        <Input
                            id="rectify-name"
                            name="name"
                            maxLength={150}
                            defaultValue={request.person?.name ?? ''}
                            aria-invalid={errors['name'] !== undefined}
                            required
                        />
                        <InputError message={errors['name']} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="rectify-mobile">Celular</Label>
                        <PhoneInput
                            id="rectify-mobile"
                            name="mobile"
                            defaultValue={request.person?.mobile ?? null}
                            invalid={errors['mobile'] !== undefined}
                        />
                        <InputError message={errors['mobile']} />
                    </div>
                    <p className="text-sm text-muted-foreground">
                        El correo no se cambia aquí: es con el que entra a su
                        enlace. Si pidió cambiarlo, respóndele que se postule
                        con el correo nuevo.
                    </p>
                </>
            )}
        </FormDialog>
    );
}
