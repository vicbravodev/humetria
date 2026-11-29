import InputError from '@/components/humetria/input-error';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

/** A choice of «Completar contrato» (the kind of contract, the unit of the salary), sent with the form by its name. */
export default function ContractTermSelect({
    name,
    label,
    options,
    value,
    error,
}: {
    name: string;
    label: string;
    options: { value: string; label: string }[];
    value: string | null;
    error: string | undefined;
}) {
    const id = `contract-${name}`;

    return (
        <div className="grid gap-2">
            <Label htmlFor={id}>{label}</Label>
            <Select
                name={name}
                {...(value === null ? {} : { defaultValue: value })}
            >
                <SelectTrigger
                    id={id}
                    aria-invalid={error === undefined ? undefined : true}
                >
                    <SelectValue placeholder="Elige una opción" />
                </SelectTrigger>
                <SelectContent>
                    {options.map((option) => (
                        <SelectItem key={option.value} value={option.value}>
                            {option.label}
                        </SelectItem>
                    ))}
                </SelectContent>
            </Select>
            <InputError message={error} />
        </div>
    );
}
