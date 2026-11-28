import Combobox from '@/components/humetria/combobox';
import InputError from '@/components/humetria/input-error';
import { Label } from '@/components/ui/label';
import type { OptionSource } from '@/hooks/use-option-search';
import type { ChoiceOption } from '@/types';

/** A field chosen by searching on the server (a work center, an area); `allowNew` lets the person add what they typed. */
export default function EmployeeChoiceField({
    name,
    label,
    source,
    defaultValue,
    error,
    allowNew = false,
    placeholder,
    optional = false,
    onChange,
}: {
    name: string;
    label: string;
    source: OptionSource;
    defaultValue: ChoiceOption | undefined;
    error: string | undefined;
    allowNew?: boolean;
    /** What shows while nothing is chosen; by default it asks to choose, or to type when `allowNew`. */
    placeholder?: string;
    /** Marks the label «(opcional)», in muted text, as FormField does. */
    optional?: boolean;
    /** Called with each choice, for whoever needs to know it before the form is sent. */
    onChange?: (option: ChoiceOption) => void;
}) {
    const id = `employee-${name}`;

    return (
        // One column that may shrink: a long name is cut in its field instead of widening it over the next one.
        <div className="grid min-w-0 grid-cols-[minmax(0,1fr)] gap-2">
            <Label htmlFor={id}>
                {label}
                {optional && (
                    <span className="font-normal text-muted-foreground">
                        {' '}
                        (opcional)
                    </span>
                )}
            </Label>
            <Combobox
                id={id}
                name={name}
                source={source}
                defaultValue={defaultValue}
                placeholder={
                    placeholder ??
                    (allowNew ? 'Elige o escribe una' : 'Elige uno')
                }
                invalid={error !== undefined}
                describedBy={error === undefined ? undefined : `${id}-error`}
                {...(onChange === undefined ? {} : { onChange })}
            />
            <InputError id={`${id}-error`} message={error} />
        </div>
    );
}
