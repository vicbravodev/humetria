import { useId } from 'react';
import type { ReactNode } from 'react';
import { isChosen, optionCardClass, optionInputClass } from '@/lib/option-card';
import { cn } from '@/lib/utils';

export type CardOption<V extends string = string> = {
    value: V;
    label: ReactNode;
    hint?: ReactNode;
    disabled?: boolean | undefined;
};

/**
 * The options of a server form as cards (the look of OptionCard) under their legend: radios for one, checkboxes for
 * several, each sent by `name` as it is. Left to the form with `defaultValue`, or controlled with `value` and
 * `onChange`. The error goes under the cards.
 */
export default function OptionCardGroup<V extends string>({
    name,
    legend,
    legendHidden = false,
    type = 'radio',
    options,
    defaultValue,
    value,
    onChange,
    columns = 1,
    error,
    className,
}: {
    name: string;
    legend: ReactNode;
    /** The legend is only read aloud: the page already asks it. */
    legendHidden?: boolean;
    type?: 'radio' | 'checkbox';
    options: CardOption<V>[];
    defaultValue?: V | V[] | undefined;
    value?: V | V[] | undefined;
    /** Called with the value of the option that changed. */
    onChange?: ((value: V) => void) | undefined;
    /** How many cards share a row from `sm` up. */
    columns?: 1 | 2 | 3;
    error?: string | undefined;
    /** Places the group (a maximum height that scrolls, say). */
    className?: string;
}) {
    const errorId = useId();

    return (
        <fieldset
            className={cn('grid gap-2', className)}
            aria-invalid={error === undefined ? undefined : true}
            aria-describedby={error === undefined ? undefined : errorId}
        >
            <legend
                className={
                    legendHidden ? 'sr-only' : 'mb-1 text-sm font-medium'
                }
            >
                {legend}
            </legend>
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
                        className={optionCardClass({
                            compact: false,
                            withHint: option.hint !== undefined,
                        })}
                    >
                        <input
                            type={type}
                            name={name}
                            value={option.value}
                            checked={isChosen(value, option.value)}
                            defaultChecked={isChosen(
                                defaultValue,
                                option.value,
                            )}
                            disabled={option.disabled}
                            onChange={() => onChange?.(option.value)}
                            className={optionInputClass({
                                hidden: false,
                                withHint: option.hint !== undefined,
                            })}
                        />
                        {option.hint === undefined ? (
                            option.label
                        ) : (
                            <span className="flex min-w-0 flex-col">
                                <span className="font-medium">
                                    {option.label}
                                </span>
                                <span className="text-sm font-normal text-muted-foreground">
                                    {option.hint}
                                </span>
                            </span>
                        )}
                    </label>
                ))}
            </div>
            {error !== undefined && (
                <p
                    id={errorId}
                    role="alert"
                    className="text-sm text-destructive"
                >
                    {error}
                </p>
            )}
        </fieldset>
    );
}
