import { optionCardClass, optionInputClass } from '@/lib/option-card';
import { cn } from '@/lib/utils';

/**
 * One of a short fixed list, as choice cards: the checked one turns its border and fill to the accent. Large, the legend is
 * the question of the page and each card is a 52 px row (boards V2-Aplica, V2-Aplica-Otras).
 */
export default function ChoiceField<V extends string | number>({
    name,
    legend,
    options,
    value,
    onChange,
    error,
    columns = 1,
    size = 'default',
    hint,
}: {
    name: string;
    legend: string;
    options: { value: V; label: string }[];
    value: V | null;
    onChange: (value: V) => void;
    error?: string | undefined;
    /** How many choices share a row from `sm` up. */
    columns?: 1 | 2 | 3;
    size?: 'default' | 'lg';
    /** A line under a large legend that helps answer it. */
    hint?: string;
}) {
    const large = size === 'lg';

    return (
        <fieldset className="grid gap-2">
            <legend
                className={
                    large
                        ? 'mb-3 text-xl leading-7 font-semibold tracking-[-0.01em] text-balance md:text-2xl md:leading-8'
                        : 'mb-1 text-sm font-medium'
                }
            >
                {legend}
            </legend>
            {hint !== undefined && (
                <p className="mb-2 text-muted-foreground">{hint}</p>
            )}
            <div
                className={cn(
                    'grid gap-2',
                    columns === 2 && 'sm:grid-cols-2',
                    columns === 3 && 'sm:grid-cols-3',
                )}
            >
                {options.map((option) => (
                    <label
                        key={option.value}
                        className={optionCardClass(
                            { compact: false, withHint: false },
                            large ? 'min-h-[52px] text-lg' : undefined,
                        )}
                    >
                        <input
                            type="radio"
                            name={name}
                            value={option.value}
                            checked={option.value === value}
                            onChange={() => onChange(option.value)}
                            className={optionInputClass({
                                hidden: false,
                                withHint: false,
                            })}
                        />
                        {option.label}
                    </label>
                ))}
            </div>
            {error !== undefined && (
                <p role="alert" className="text-sm text-destructive">
                    {error}
                </p>
            )}
        </fieldset>
    );
}
