import type { ReactNode } from 'react';
import InputError from '@/components/humetria/input-error';
import { Label } from '@/components/ui/label';

/** A labelled field searched on the server, with its help and its error under it, both read with it. */
export default function SignupLinkChoiceField({
    id,
    name,
    label,
    hint,
    optional = false,
    error,
    children,
}: {
    id: string;
    name: string;
    label: string;
    hint: string;
    optional?: boolean;
    error: string | undefined;
    children: (field: {
        invalid: boolean;
        describedBy: string;
        name: string;
    }) => ReactNode;
}) {
    return (
        <div className="grid min-w-0 grid-cols-[minmax(0,1fr)] gap-2">
            <Label htmlFor={id} optional={optional}>
                {label}
            </Label>
            {children({
                invalid: error !== undefined,
                describedBy: `${id}-hint ${id}-error`,
                name,
            })}
            <p id={`${id}-hint`} className="text-caption text-muted-foreground">
                {hint}
            </p>
            <InputError id={`${id}-error`} message={error} />
        </div>
    );
}
