import { cn } from '@/lib/utils';

/**
 * The look of OptionCard and OptionCardGroup, the two pieces of the design system that draw an option of a form as a
 * card. Only they use it: anywhere else the card is drawn with them (DesignSystemReuseTest).
 */
const CARD =
    'flex min-h-11 cursor-pointer gap-3 rounded-lg border border-input bg-card py-2.5 transition-colors duration-100 ease-out hover:bg-muted has-checked:border-2 has-checked:border-primary has-checked:bg-accent has-checked:py-[9px] has-checked:font-medium has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-ring has-disabled:cursor-not-allowed has-disabled:opacity-60 has-disabled:hover:bg-card';

/** The card: the chosen one gives back to its padding the pixel its 2 px border takes. */
export function optionCardClass(
    shape: { compact: boolean; withHint: boolean },
    className?: string,
): string {
    return cn(
        CARD,
        shape.compact
            ? 'px-3 has-checked:px-[11px]'
            : 'px-4 has-checked:px-[15px]',
        shape.withHint ? 'items-start' : 'items-center',
        className,
    );
}

/** The native control inside the card, or only its name read aloud when the card itself is the control. */
export function optionInputClass(shape: {
    hidden: boolean;
    withHint: boolean;
}): string {
    if (shape.hidden) {
        return 'sr-only';
    }

    return shape.withHint
        ? 'size-5 shrink-0 accent-primary mt-0.5'
        : 'size-5 shrink-0 accent-primary';
}

/** Whether an option is among the chosen, or undefined when there is nothing to compare with (left to the form). */
export function isChosen<V extends string>(
    chosen: V | V[] | undefined,
    value: V,
): boolean | undefined {
    if (chosen === undefined) {
        return undefined;
    }

    return Array.isArray(chosen) ? chosen.includes(value) : chosen === value;
}
