import { cn } from '@/lib/utils';

/**
 * The look of an option drawn as a card, shared by the five pieces of the design system that draw one: OptionCard,
 * OptionCardGroup, ChoiceField, OptionRows and PillChoice, and by a piece that holds its own options (the dossier of an
 * inspection: a piece does not import another). A module never uses it: it draws the card with them (DesignSystemReuseTest).
 */
const CARD =
    'flex min-h-11 cursor-pointer gap-3 rounded-lg border border-input bg-card py-2.5 transition-colors duration-instant ease-out hover:bg-muted has-checked:border-2 has-checked:border-primary has-checked:bg-accent has-checked:py-[9px]';

/**
 * The weight, the focus and the disabled state, read from the card's control: any one inside it, or only its own in a
 * box with fields (whose label takes the weight, so the fields keep theirs).
 */
const OWN_STATE =
    'has-checked:font-medium has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-ring has-disabled:cursor-not-allowed has-disabled:opacity-50 has-disabled:hover:bg-card';
const BOXED_STATE =
    'has-[>div>label>input:focus-visible]:outline-2 has-[>div>label>input:focus-visible]:outline-offset-2 has-[>div>label>input:focus-visible]:outline-ring has-[>div>label>input:disabled]:cursor-not-allowed has-[>div>label>input:disabled]:opacity-50 has-[>div>label>input:disabled]:hover:bg-card';

/**
 * The card: the chosen one gives back to its padding the pixel its 2 px border takes. `boxed` is a card that holds fields
 * or an action besides its label (OptionCard with `body` or `trailing`): their focus is not the card's.
 */
export function optionCardClass(
    shape: { compact: boolean; withHint: boolean; boxed?: boolean },
    className?: string,
): string {
    return cn(
        CARD,
        shape.boxed === true ? BOXED_STATE : OWN_STATE,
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
