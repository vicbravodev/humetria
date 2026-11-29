import OptionCard from '@/components/humetria/option-card';
import type { ComplaintTypeOption } from '@/types';

/** Step 1 of 4: what the person wants to report. */
export default function StepType({
    types,
    value,
    onChange,
}: {
    types: ComplaintTypeOption[];
    value: string;
    onChange: (type: string) => void;
}) {
    return (
        <fieldset className="flex flex-col gap-3">
            <legend className="mb-1 text-2xl font-semibold">
                ¿Qué quiere reportar?
            </legend>
            {types.map((type) => (
                <OptionCard
                    key={type.value}
                    name="type"
                    value={type.value}
                    checked={value === type.value}
                    onChange={() => onChange(type.value)}
                    hint={<span className="text-base">{type.hint}</span>}
                    className="min-h-14"
                >
                    {type.label}
                </OptionCard>
            ))}
        </fieldset>
    );
}
