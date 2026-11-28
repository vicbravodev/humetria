import { optionCardClass, optionInputClass } from '@/lib/option-card';

/**
 * A short question answered with pills in a row (board V3-Onboarding: Sí, No; the sector): native radios, so the arrows
 * move between them, with a 44 px touch target. The chosen one takes the accent.
 */
export default function PillChoice<V extends string>({
    name,
    legend,
    options,
    value,
    onChange,
}: {
    name: string;
    legend: string;
    options: { value: V; label: string }[];
    value: V | null;
    onChange: (value: V) => void;
}) {
    return (
        <fieldset className="flex flex-col gap-2.5">
            <legend className="mb-2.5 font-medium">{legend}</legend>
            <div className="flex flex-wrap gap-2">
                {options.map((option) => (
                    <label
                        key={option.value}
                        className={optionCardClass(
                            { compact: false, withHint: false },
                            'inline-flex',
                        )}
                    >
                        <input
                            type="radio"
                            name={name}
                            value={option.value}
                            checked={option.value === value}
                            onChange={() => onChange(option.value)}
                            className={optionInputClass({
                                hidden: true,
                                withHint: false,
                            })}
                        />
                        {option.label}
                    </label>
                ))}
            </div>
        </fieldset>
    );
}
