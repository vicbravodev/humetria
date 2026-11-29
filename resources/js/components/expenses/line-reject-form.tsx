import FormDialog from '@/components/humetria/form-dialog';
import InputError from '@/components/humetria/input-error';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { reject } from '@/routes/tenant/expenses/lines';

/** The reason accounting writes when it rejects one receipt: the person reads it, and replaces it or takes it out. */
export default function LineRejectForm({
    target,
    category,
    open,
    onOpenChange,
}: {
    target: { tenant: string; expenseRequest: string; line: string };
    category: string;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const id = `reject-line-${target.line}`;

    return (
        <FormDialog
            open={open}
            onOpenChange={onOpenChange}
            title={`Rechazar comprobante de ${category}`}
            description="La persona leerá el motivo y podrá reemplazarlo o quitar ese gasto."
            form={reject.form(target)}
            submit="Rechazar comprobante"
            tone="destructive"
        >
            {(errors) => (
                <div className="grid gap-2">
                    <Label htmlFor={id}>Motivo del rechazo</Label>
                    <Textarea
                        id={id}
                        name="reason"
                        rows={3}
                        maxLength={500}
                        aria-invalid={
                            errors['reason'] === undefined ? undefined : true
                        }
                    />
                    <InputError message={errors['reason']} />
                </div>
            )}
        </FormDialog>
    );
}
