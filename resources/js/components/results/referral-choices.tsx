import OptionCard from '@/components/humetria/option-card';
import { cn } from '@/lib/utils';

/**
 * One choice of the channeling as cards with a name and a line under it (board V4-N035-Canalizacion), two to a row from
 * `sm` up. A choice that cannot be taken says why under its name.
 */
export default function ReferralChoices<V extends string>({
    name,
    legend,
    options,
    value,
    onChange,
    columns,
}: {
    name: string;
    legend: string;
    options: { value: V; label: string; hint: string; disabled?: boolean }[];
    value: V | null;
    onChange: (value: V) => void;
    columns: 1 | 2;
}) {
    return (
        <fieldset className="grid gap-2.5">
            <legend className="mb-3 text-lg font-semibold">{legend}</legend>
            <div
                className={cn(
                    'grid gap-2.5',
                    columns === 2 && '@lg:grid-cols-2',
                )}
            >
                {options.map((option) => (
                    <OptionCard
                        key={option.value}
                        name={name}
                        value={option.value}
                        checked={value === option.value}
                        disabled={option.disabled}
                        onChange={() => onChange(option.value)}
                        hint={option.hint}
                        className="min-h-[64px]"
                    >
                        {option.label}
                    </OptionCard>
                ))}
            </div>
        </fieldset>
    );
}
