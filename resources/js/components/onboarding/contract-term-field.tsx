import type { HTMLAttributes } from 'react';
import InputError from '@/components/humetria/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';

/** A field of «Completar contrato»: its label, the value the contract has today, and the server's error under it. */
export default function ContractTermField({
    name,
    label,
    value,
    error,
    type = 'text',
    multiline = false,
    placeholder,
    inputMode,
}: {
    name: string;
    label: string;
    value: string | null;
    error: string | undefined;
    type?: 'text' | 'date' | 'number';
    multiline?: boolean;
    placeholder?: string;
    inputMode?: HTMLAttributes<HTMLInputElement>['inputMode'];
}) {
    const id = `contract-${name}`;
    const invalid = error === undefined ? undefined : true;

    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>{label}</Label>
            {multiline ? (
                <Textarea
                    id={id}
                    name={name}
                    rows={3}
                    maxLength={5000}
                    defaultValue={value ?? ''}
                    aria-invalid={invalid}
                />
            ) : (
                <Input
                    id={id}
                    name={name}
                    type={type}
                    defaultValue={value ?? ''}
                    aria-invalid={invalid}
                    {...(type === 'number' ? { min: 0 } : {})}
                    {...(placeholder === undefined ? {} : { placeholder })}
                    {...(inputMode === undefined ? {} : { inputMode })}
                />
            )}
            <InputError message={error} />
        </div>
    );
}
