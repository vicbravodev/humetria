import type { ReactNode } from 'react';
import InputError from '@/components/humetria/input-error';
import { Label } from '@/components/ui/label';

/** A field of the editor: its label, the control, a line that explains it and its error. */
export default function VacancyField({
    id,
    label,
    children,
    hint,
    error,
    optional = false,
}: {
    id: string;
    label: string;
    children: ReactNode;
    hint?: string | undefined;
    error?: string | undefined;
    optional?: boolean;
}) {
    return (
        <div className="flex min-w-0 flex-col gap-2">
            <Label htmlFor={id} optional={optional}>
                {label}
            </Label>
            {children}
            {hint !== undefined && (
                <span className="text-sm text-muted-foreground">{hint}</span>
            )}
            <InputError message={error} />
        </div>
    );
}
