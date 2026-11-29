import type { ComponentProps } from 'react';
import InputError from '@/components/humetria/input-error';
import PesosInput from '@/components/humetria/pesos-input';
import { Input } from '@/components/ui/input';
import {
    InputGroup,
    InputGroupInput,
    InputGroupText,
} from '@/components/ui/input-group';
import { Label } from '@/components/ui/label';

export type FormFieldProps = Omit<ComponentProps<'input'>, 'id' | 'name'> & {
    name: string;
    label: string;
    /** The id is `${idPrefix}-${name}`, so two forms on a page never share one. */
    idPrefix?: string;
    /** Text shown before the input, like the /admin/ of an address. */
    prefix?: string;
    /** An amount in Mexican pesos: «$» before it and «MXN» after it (PesosInput). */
    pesos?: boolean;
    error?: string | undefined;
    /** Help that stays under the field while typing, read with it (never in the placeholder). */
    hint?: string;
    /** Marks the label «opcional», in muted text (Label's mark). */
    optional?: boolean;
};

/** A labelled text field with its hint and error under it, both read with it. */
export default function FormField({
    name,
    label,
    idPrefix = 'field',
    prefix,
    pesos = false,
    error,
    hint,
    optional = false,
    ...input
}: FormFieldProps) {
    const id = `${idPrefix}-${name}`;
    const errorId = `${id}-error`;
    const hintId = `${id}-hint`;
    const describedBy =
        [
            hint === undefined ? undefined : hintId,
            error === undefined ? undefined : errorId,
        ]
            .filter((part) => part !== undefined)
            .join(' ') || undefined;
    const control = {
        ...input,
        id,
        name,
        'aria-invalid': error === undefined ? undefined : true,
        'aria-describedby': describedBy,
    };

    return (
        <div className="grid gap-2">
            <Label htmlFor={id} optional={optional}>
                {label}
            </Label>
            {pesos ? (
                <PesosInput {...control} />
            ) : prefix === undefined ? (
                <Input {...control} />
            ) : (
                // The prefix sits inside the box, as part of the address being typed.
                <InputGroup>
                    <InputGroupText>{prefix}</InputGroupText>
                    <InputGroupInput {...control} />
                </InputGroup>
            )}
            {hint !== undefined && (
                <p id={hintId} className="text-caption text-muted-foreground">
                    {hint}
                </p>
            )}
            <InputError id={errorId} message={error} />
        </div>
    );
}
