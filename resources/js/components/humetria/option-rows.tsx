import { optionCardClass, optionInputClass } from '@/lib/option-card';
import { cn } from '@/lib/utils';
import type { FlowAnswer, FlowOption } from '@/lib/question-flow';
import { toggled } from '@/lib/question-flow';

/**
 * The options of one question as 52 px rows (boards V2-Politica and V3-Doc-Riesgos): radios for one choice, checkboxes for
 * several. The chosen ones turn their border and fill to the accent.
 */
export default function OptionRows({
    name,
    legend,
    shown,
    options,
    multiple,
    columns,
    value,
    onChange,
    describedBy,
}: {
    name: string;
    legend: string;
    /** Whether the legend is shown, or only read aloud. */
    shown: boolean;
    options: FlowOption[];
    multiple: boolean;
    columns: number;
    value: FlowAnswer;
    onChange: (value: string | string[]) => void;
    /** The id of what describes the whole question, such as its error. */
    describedBy?: string | undefined;
}) {
    const chosen = Array.isArray(value) ? value : [];

    return (
        <fieldset className="grid gap-2.5" aria-describedby={describedBy}>
            <legend className={shown ? 'mb-2.5 font-medium' : 'sr-only'}>
                {legend}
            </legend>
            <div
                className={cn(
                    'grid gap-2.5',
                    columns === 2 && 'sm:grid-cols-2',
                )}
            >
                {options.map((option) => (
                    <label
                        key={option.value}
                        className={optionCardClass(
                            { compact: false, withHint: false },
                            'min-h-[52px] text-lg transition-[color,background-color,border-color,scale] active:scale-[0.99] motion-reduce:active:scale-100',
                        )}
                    >
                        <input
                            type={multiple ? 'checkbox' : 'radio'}
                            name={name}
                            value={option.value}
                            checked={
                                multiple
                                    ? chosen.includes(option.value)
                                    : value === option.value
                            }
                            onChange={() =>
                                onChange(
                                    multiple
                                        ? toggled(chosen, option.value)
                                        : option.value,
                                )
                            }
                            className={optionInputClass({
                                hidden: false,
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
