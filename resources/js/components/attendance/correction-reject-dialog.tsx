import FormDialog from '@/components/humetria/form-dialog';
import InputError from '@/components/humetria/input-error';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { rejectWords, type Decision } from '@/lib/attendance/correction-day';
import { firstName } from '@/lib/attendance/punch-view';
import { resolve } from '@/routes/tenant/attendance/corrections';
import type { CorrectionDetail } from '@/types';

/** Whatever rejects a mark: the note the person reads in «Mi semana», which the server asks for. */
export default function CorrectionRejectDialog({
    detail,
    decisions,
    open,
    onOpenChange,
}: {
    detail: CorrectionDetail;
    decisions: readonly Decision[];
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const tenantSlug = useTenantSlug();
    const first = firstName(detail.person.name);
    const words = rejectWords(first, decisions);

    return (
        <FormDialog
            open={open}
            onOpenChange={onOpenChange}
            title={words.title}
            description={words.description}
            form={resolve.form({ tenant: tenantSlug })}
            submit={words.submit}
            // It is resolved once and cannot be undone (DESIGN.md, «Destructive»), like revoking a screen.
            tone="destructive"
        >
            {(errors) => (
                <div className="grid gap-2">
                    {decisions.map((decision, place) => (
                        <span key={decision.id} className="hidden">
                            <input
                                type="hidden"
                                name={`decisions[${place}][id]`}
                                value={decision.id}
                            />
                            <input
                                type="hidden"
                                name={`decisions[${place}][approve]`}
                                value={decision.approve ? '1' : '0'}
                            />
                        </span>
                    ))}
                    <Label htmlFor="correction-note">Nota para {first}</Label>
                    <Textarea
                        id="correction-note"
                        name="note"
                        rows={3}
                        aria-invalid={
                            errors['note'] === undefined ? undefined : true
                        }
                        placeholder="Por ejemplo: La cámara de la entrada lo muestra llegando a otra hora. La próxima vez avise a su supervisor el mismo día."
                    />
                    <InputError message={errors['note']} />
                </div>
            )}
        </FormDialog>
    );
}
