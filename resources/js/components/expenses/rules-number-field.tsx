import InputError from '@/components/humetria/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

/** A whole number of the rules of Gastos, with its label, its range and what it means. */
export default function RulesNumberField({
    name,
    label,
    hint,
    range,
    defaultValue,
    error,
}: {
    name: string;
    label: string;
    hint: string;
    range: [number, number];
    defaultValue: number;
    error: string | undefined;
}) {
    const id = `expenses-${name}`;

    return (
        <div className="grid content-start gap-2">
            <Label htmlFor={id}>{label}</Label>
            <Input
                id={id}
                name={name}
                type="number"
                inputMode="numeric"
                min={range[0]}
                max={range[1]}
                defaultValue={defaultValue}
                aria-describedby={`${id}-hint`}
                aria-invalid={error !== undefined || undefined}
            />
            <p id={`${id}-hint`} className="text-caption text-muted-foreground">
                {hint}
            </p>
            <InputError message={error} />
        </div>
    );
}
