import DatePicker from '@/components/humetria/date-picker';
import InputError from '@/components/humetria/input-error';
import { Label } from '@/components/ui/label';

/** A day of «Completar contrato» (the end of a contract for a set time or work), with the design system's picker. */
export default function ContractTermDate({
    name,
    label,
    value,
    error,
}: {
    name: string;
    label: string;
    value: string | null;
    error: string | undefined;
}) {
    const id = `contract-${name}`;

    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>{label}</Label>
            <DatePicker
                id={id}
                name={name}
                defaultValue={value ?? ''}
                invalid={error !== undefined}
                describedBy={`${id}-error`}
            />
            <InputError id={`${id}-error`} message={error} />
        </div>
    );
}
