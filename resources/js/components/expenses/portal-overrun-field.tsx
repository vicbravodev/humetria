import InputError from '@/components/humetria/input-error';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';

/**
 * Why an expense goes past the person's policy (C-17): quien aprueba y contabilidad lo leen junto al gasto. It comes up as
 * soon as the amount goes past a cap, or when the server says so. A line of a form goes by its index; one expense of a
 * list, by its own field (`field`), and may say what it goes past (`hint`). Where it is asked later, when the proof is sent
 * (P14), it may be left empty (`later`), and its `hint` says so.
 */
export default function PortalOverrunField({
    index = 0,
    field,
    hint = 'Este gasto pasa de lo que permite su política.',
    error,
    later = false,
}: {
    index?: number;
    field?: { id: string; name: string };
    hint?: string;
    error: string | undefined;
    later?: boolean;
}) {
    const id = field?.id ?? `expense-line-${index}-overrun`;

    return (
        <div className="grid gap-2">
            <Label htmlFor={id} optional={later}>
                ¿Por qué se pasó de su política?
            </Label>
            <Textarea
                id={id}
                name={field?.name ?? `lines[${index}][overrun_reason]`}
                // The server says what is missing, in its words: never the browser's bubble.
                aria-required={!later}
                maxLength={500}
                rows={2}
                className="text-base"
                aria-describedby={`${id}-hint${error === undefined ? '' : ` ${id}-error`}`}
                aria-invalid={error === undefined ? undefined : true}
            />
            <p id={`${id}-hint`} className="text-meta text-muted-foreground">
                {hint} Quien aprueba y contabilidad leerán su explicación.
            </p>
            <InputError id={`${id}-error`} message={error} />
        </div>
    );
}
