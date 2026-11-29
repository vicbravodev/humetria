import { useState } from 'react';
import InputError from '@/components/humetria/input-error';
import PesosInput from '@/components/humetria/pesos-input';
import { Label } from '@/components/ui/label';
import { formatPesos, rawPesos } from '@/lib/pesos-input';

/**
 * An amount in Mexican pesos: it is written as pesos are, «15,000.00», when the field is left, and edited as a plain number
 * while it has the focus. The form sends the plain number (`name`, in a hidden field): the server never sees the commas.
 */
export default function PesosField({
    name,
    label,
    idPrefix = 'field',
    defaultValue = '',
    placeholder,
    error,
    onValueChange,
}: {
    name: string;
    label: string;
    idPrefix?: string;
    /** The plain amount it starts with: "15000". */
    defaultValue?: string | undefined;
    placeholder?: string;
    error?: string | undefined;
    /** Told each time what is written changes, as it is written («1,600.50»). */
    onValueChange?: (text: string) => void;
}) {
    const id = `${idPrefix}-${name}`;
    const errorId = `${id}-error`;
    const [text, setText] = useState(
        () => formatPesos(defaultValue) ?? defaultValue,
    );

    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>{label}</Label>
            <PesosInput
                id={id}
                value={text}
                {...(placeholder === undefined ? {} : { placeholder })}
                aria-invalid={error === undefined ? undefined : true}
                aria-describedby={error === undefined ? undefined : errorId}
                onChange={(event) => {
                    setText(event.target.value);
                    onValueChange?.(event.target.value);
                }}
                onFocus={() => setText((current) => rawPesos(current))}
                onBlur={() =>
                    setText(
                        (current) => formatPesos(rawPesos(current)) ?? current,
                    )
                }
            />
            <input type="hidden" name={name} value={rawPesos(text)} />
            <InputError id={errorId} message={error} />
        </div>
    );
}
