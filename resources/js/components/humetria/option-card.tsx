import type { ReactNode } from 'react';
import { optionCardClass, optionInputClass } from '@/lib/option-card';
import { cn } from '@/lib/utils';

/**
 * One option of a form as a card: a native radio or checkbox inside its label, sent with the form by its `name`. The
 * chosen one turns its border to 2 px in primary, its fill to the accent and its text to 500. Controlled with `checked`,
 * or left to the form with `defaultChecked`. `className` places the card (its width, its height, `flex-col`), never
 * its chosen state. For a list of options under one legend, OptionCardGroup. With `trailing` (a button beside the label,
 * like «Quitar») or `body` (the fields the option opens while chosen), the card is a box that holds the label and them,
 * so no control sits inside the label; `name` is then optional, for an option that is only state on the page.
 */
export default function OptionCard({
    type = 'radio',
    name,
    value,
    checked,
    defaultChecked,
    onChange,
    disabled,
    hint,
    hideInput = false,
    compact = false,
    className,
    test,
    trailing,
    body,
    children,
}: {
    type?: 'radio' | 'checkbox';
    name?: string;
    value: string | number;
    checked?: boolean | undefined;
    defaultChecked?: boolean | undefined;
    /** Called with whether the option is now chosen. */
    onChange?: ((checked: boolean) => void) | undefined;
    disabled?: boolean | undefined;
    /** A line under the label that says what it means. */
    hint?: ReactNode;
    /** The card itself is the control: the input is only read aloud. */
    hideInput?: boolean;
    /** 12 px at the sides instead of 16, for narrow cards in a row. */
    compact?: boolean;
    className?: string;
    /** The `data-test` of the card. */
    test?: string;
    /** Beside the label, outside it: an action on the option (remove it). */
    trailing?: ReactNode;
    /** Under the label, outside it: what the option opens while chosen. */
    body?: ReactNode;
    children: ReactNode;
}) {
    const withHint = hint !== undefined;
    const boxed = trailing !== undefined || body !== undefined;
    const label = (
        <label
            data-test={boxed ? undefined : test}
            className={
                boxed
                    ? cn(
                          'flex min-w-0 flex-1 cursor-pointer gap-3 has-checked:font-medium',
                          withHint ? 'items-start' : 'items-center',
                      )
                    : optionCardClass({ compact, withHint }, className)
            }
        >
            <input
                type={type}
                name={name}
                value={value}
                checked={checked}
                defaultChecked={defaultChecked}
                disabled={disabled}
                onChange={(event) => onChange?.(event.currentTarget.checked)}
                className={optionInputClass({ hidden: hideInput, withHint })}
            />
            {withHint ? (
                <span className="flex min-w-0 flex-col">
                    <span className="font-medium">{children}</span>
                    <span className="text-sm font-normal text-muted-foreground">
                        {hint}
                    </span>
                </span>
            ) : (
                children
            )}
        </label>
    );

    if (!boxed) {
        return label;
    }

    return (
        <div
            data-test={test}
            className={optionCardClass(
                { compact, withHint, boxed: true },
                cn('flex-col items-stretch', className),
            )}
        >
            <div className="flex items-start gap-3">
                {label}
                {trailing}
            </div>
            {body}
        </div>
    );
}
