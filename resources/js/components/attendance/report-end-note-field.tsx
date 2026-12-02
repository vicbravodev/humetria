import InputError from '@/components/humetria/input-error';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';

/** RH's note on the end it adds: what the report and the person read beside the mark. */
export default function ReportEndNoteField({
    error,
}: {
    error: string | undefined;
}) {
    return (
        <div className="grid gap-2">
            <Label htmlFor="end-note">Nota</Label>
            <Textarea
                id="end-note"
                name="note"
                required
                minLength={10}
                maxLength={500}
                rows={3}
                aria-invalid={error === undefined ? undefined : true}
                aria-describedby={
                    error === undefined
                        ? 'end-note-hint'
                        : 'end-note-hint end-note-error'
                }
                placeholder="Por ejemplo: Olvidaste marcar tu salida; tu supervisor confirmó la hora."
            />
            <span id="end-note-hint" className="text-sm text-muted-foreground">
                Al menos 10 caracteres. La ven RH y la persona, junto a la
                marca.
            </span>
            <InputError id="end-note-error" message={error} />
        </div>
    );
}
