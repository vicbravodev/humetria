import InputError from '@/components/humetria/input-error';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';

/**
 * Why an expense goes past the person's policy (C-17), asked whenever it does and never optional: quien aprueba y
 * contabilidad lo leen junto al gasto. It comes up as soon as the amount goes past a cap, or when the server says so.
 */
export default function PortalOverrunField({
    index,
    error,
}: {
    index: number;
    error: string | undefined;
}) {
    const id = `expense-line-${index}-overrun`;

    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>¿Por qué se pasó de su política?</Label>
            <Textarea
                id={id}
                name={`lines[${index}][overrun_reason]`}
                // The server says what is missing, in its words: never the browser's bubble.
                aria-required
                maxLength={500}
                rows={2}
                className="text-base"
                aria-describedby={`${id}-hint${error === undefined ? '' : ` ${id}-error`}`}
                aria-invalid={error === undefined ? undefined : true}
            />
            <p id={`${id}-hint`} className="text-meta text-muted-foreground">
                Este gasto pasa de lo que permite su política. Quien aprueba y
                contabilidad leerán su explicación.
            </p>
            <InputError id={`${id}-error`} message={error} />
        </div>
    );
}
