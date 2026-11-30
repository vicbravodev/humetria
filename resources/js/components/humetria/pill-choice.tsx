import SteadyText from '@/components/humetria/steady-text';
import { optionCardClass, optionInputClass } from '@/lib/option-card';
import { cn } from '@/lib/utils';

/**
 * A short question answered with pills in a row (board V3-Onboarding: Sí, No; the sector): native radios, so the arrows
 * move between them, with a 44 px touch target. The chosen one takes the accent. `legendHidden` when the page already asks
 * the question (a heading above), so the legend is only read aloud; `size="portal"` for the portal, 48 px at 16 px, the
 * pills sharing the row from `sm` up.
 */
export default function PillChoice<V extends string>({
    name,
    legend,
    options,
    value,
    onChange,
    legendHidden = false,
    size = 'panel',
}: {
    name: string;
    legend: string;
    options: { value: V; label: string }[];
    value: V | null;
    onChange: (value: V) => void;
    legendHidden?: boolean;
    size?: 'panel' | 'portal';
}) {
    const portal = size === 'portal';

    return (
        <fieldset className="flex flex-col gap-2.5">
            <legend className={legendHidden ? 'sr-only' : 'mb-2.5 font-medium'}>
                {legend}
            </legend>
            <div
                className={
                    portal
                        ? 'flex flex-col gap-2.5 sm:flex-row'
                        : 'flex flex-wrap gap-2'
                }
            >
                {options.map((option) => (
                    <label
                        key={option.value}
                        className={optionCardClass(
                            { compact: false, withHint: false },
                            cn(
                                'transition-[color,background-color,border-color,scale] active:scale-[0.97] motion-reduce:active:scale-100',
                                portal
                                    ? 'min-h-12 justify-center text-base sm:flex-1'
                                    : 'inline-flex',
                            ),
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
                        <SteadyText text={option.label} weight="medium" />
                    </label>
                ))}
            </div>
        </fieldset>
    );
}
