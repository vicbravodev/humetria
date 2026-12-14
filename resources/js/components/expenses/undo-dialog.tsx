import FormDialog from '@/components/humetria/form-dialog';
import InputError from '@/components/humetria/input-error';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import type { ReactNode } from 'react';
import type { RouteFormDefinition } from '@/wayfinder';

/**
 * Undoing a decision of accounting (lienzo AjDeshacer, C-29): what goes back and that the person is not told, then the
 * reason, which nothing changes without. It stays in the history of the panel with who undid it and when.
 */
export default function UndoDialog({
    id,
    open,
    onOpenChange,
    title,
    description,
    until,
    form,
    trigger,
}: {
    id: string;
    open: boolean;
    onOpenChange: (open: boolean) => void;
    title: string;
    description: string;
    /** Until when it can still be undone, said under the description; null without a limit. */
    until: string | null;
    form: RouteFormDefinition<'post'>;
    trigger: ReactNode;
}) {
    return (
        <FormDialog
            open={open}
            onOpenChange={onOpenChange}
            title={title}
            description={
                until === null ? (
                    description
                ) : (
                    <>
                        {description} {until}
                    </>
                )
            }
            form={form}
            submit="Deshacer decisión"
            cancel="Volver"
            trigger={trigger}
        >
            {(errors) => (
                <div className="grid gap-2">
                    <Label htmlFor={`undo-${id}`}>Motivo</Label>
                    <Textarea
                        id={`undo-${id}`}
                        name="reason"
                        rows={3}
                        maxLength={500}
                        required
                        aria-describedby={`undo-${id}-hint`}
                        aria-invalid={
                            errors['reason'] === undefined ? undefined : true
                        }
                    />
                    <p
                        id={`undo-${id}-hint`}
                        className="text-meta text-muted-foreground"
                    >
                        Queda en el historial del panel con su nombre y la hora.
                    </p>
                    <InputError message={errors['reason']} />
                    <InputError message={errors['request']} />
                </div>
            )}
        </FormDialog>
    );
}
