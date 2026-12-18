import type { ReactNode } from 'react';
import InputError from '@/components/humetria/input-error';
import { Label } from '@/components/ui/label';

/** A field of «Mi ingreso»: its label, the control, a line of help and its error. */
export default function PortalField({
    id,
    label,
    help,
    error,
    children,
}: {
    id: string;
    label: string;
    help?: string | undefined;
    error?: string | undefined;
    children: ReactNode;
}) {
    return (
        <div className="flex flex-col gap-2">
            <Label htmlFor={id}>{label}</Label>
            {children}
            {help !== undefined && (
                <span className="text-sm text-muted-foreground">{help}</span>
            )}
            <InputError message={error} />
        </div>
    );
}
