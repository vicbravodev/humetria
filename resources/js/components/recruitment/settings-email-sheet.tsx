import FormSheet from '@/components/humetria/form-sheet';
import InputError from '@/components/humetria/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { update } from '@/routes/tenant/recruitment/settings/emails';
import type { RecruitmentEmailTemplate } from '@/types';

/** The subject and the text of one email to the candidates, with the three variables it may carry. */
export default function SettingsEmailSheet({
    open,
    onOpenChange,
    email,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    email: RecruitmentEmailTemplate;
}) {
    const tenantSlug = useTenantSlug();
    const id = `email-${email.type}`;

    return (
        <FormSheet
            open={open}
            onOpenChange={onOpenChange}
            title={email.label}
            description="Puedes usar {{candidato}}, {{vacante}} y {{empresa}}; se cambian por sus datos al enviarlo. Al candidato se le habla de usted."
            form={update.form({ tenant: tenantSlug, type: email.type })}
            submit="Guardar correo"
        >
            {(errors) => (
                <div className="grid gap-5">
                    <div className="grid gap-2">
                        <Label htmlFor={`${id}-subject`}>Asunto</Label>
                        <Input
                            id={`${id}-subject`}
                            name="subject"
                            maxLength={160}
                            defaultValue={email.subject}
                            aria-invalid={
                                errors['subject'] !== undefined || undefined
                            }
                        />
                        <InputError message={errors['subject']} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor={`${id}-body`}>Texto</Label>
                        <Textarea
                            id={`${id}-body`}
                            name="body"
                            rows={12}
                            maxLength={5000}
                            defaultValue={email.body}
                            aria-invalid={
                                errors['body'] !== undefined || undefined
                            }
                        />
                        <InputError message={errors['body']} />
                    </div>
                </div>
            )}
        </FormSheet>
    );
}
