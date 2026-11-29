import { useState } from 'react';
import FormDialog from '@/components/humetria/form-dialog';
import InputError from '@/components/humetria/input-error';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { review } from '@/routes/tenant/telework/notices';

/** Reviews a notice with a note. It is done once: the note stays as evidence. */
export default function NoticeReviewDialog({
    noticeId,
    person,
}: {
    noticeId: string;
    person: string;
}) {
    const tenantSlug = useTenantSlug();
    const [open, setOpen] = useState(false);
    const id = `review-note-${noticeId}`;

    return (
        <>
            <Button variant="outline" onClick={() => setOpen(true)}>
                Revisar
            </Button>
            <FormDialog
                open={open}
                onOpenChange={setOpen}
                title={`Revisar el aviso de ${person}`}
                description="Anota qué se hará o por qué no hace falta actuar. La revisión se hace una vez y queda como constancia."
                form={review.form({ tenant: tenantSlug, notice: noticeId })}
                submit="Registrar revisión"
            >
                {(errors) => (
                    <div className="grid gap-2">
                        <Label htmlFor={id}>Nota de la revisión</Label>
                        <Textarea
                            id={id}
                            name="note"
                            maxLength={2000}
                            aria-invalid={
                                errors['note'] === undefined ? undefined : true
                            }
                            aria-describedby={`${id}-error`}
                        />
                        <InputError
                            id={`${id}-error`}
                            message={errors['note'] ?? errors['notice']}
                        />
                    </div>
                )}
            </FormDialog>
        </>
    );
}
