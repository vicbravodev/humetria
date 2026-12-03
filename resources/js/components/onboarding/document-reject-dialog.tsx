import { useState } from 'react';
import FormDialog from '@/components/humetria/form-dialog';
import InputError from '@/components/humetria/input-error';
import OptionRows from '@/components/humetria/option-rows';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { REJECTION_REASONS } from '@/lib/hiring/onboarding-files';
import { reject } from '@/routes/tenant/onboarding/documents';

/** «Rechazar»: why the document goes back and, if RH wants, what to correct; the person reads both by email. */
export default function DocumentRejectDialog({
    document,
    person,
    open,
    onOpenChange,
    onAccepted,
}: {
    document: { id: string; name: string };
    person: string;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onAccepted: () => void;
}) {
    const tenantSlug = useTenantSlug();
    const [reason, setReason] = useState<string | null>(null);
    const noteId = `reject-note-${document.id}`;

    return (
        <FormDialog
            open={open}
            onOpenChange={onOpenChange}
            onAccepted={onAccepted}
            title={`¿Por qué rechazas «${document.name}»?`}
            description={`${person} recibe el motivo por correo y podrá subir otro desde su portal.`}
            form={reject.form({ tenant: tenantSlug, document: document.id })}
            submit="Rechazar documento"
        >
            {(errors) => (
                <>
                    <div className="grid gap-2">
                        <OptionRows
                            name="reason"
                            legend="Motivo"
                            shown
                            options={REJECTION_REASONS}
                            multiple={false}
                            columns={1}
                            value={reason}
                            onChange={(value) =>
                                setReason(
                                    typeof value === 'string' ? value : null,
                                )
                            }
                        />
                        <InputError message={errors['reason']} />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor={noteId} optional>
                            Qué debe corregir
                        </Label>
                        <Textarea
                            id={noteId}
                            name="note"
                            rows={2}
                            maxLength={500}
                            aria-invalid={
                                errors['note'] !== undefined || undefined
                            }
                        />
                        <InputError
                            message={errors['note'] ?? errors['document']}
                        />
                    </div>
                </>
            )}
        </FormDialog>
    );
}
