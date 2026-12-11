import { cn } from '@/lib/utils';

/**
 * Two or three choices side by side in a quiet track (lienzo PortalNueva: Anticipo / Reembolso), the chosen one raised as a
 * card: native radios, so the arrows move between them, each 48 px tall at least. A line under each name when it helps.
 */
export default function SegmentedControl<V extends string>({
    name,
    label,
    options,
    value,
    onChange,
}: {
    /** The name the form sends it under; without one it only steers the page. */
    name?: string;
    label: string;
    options: { value: V; label: string; hint?: string }[];
    value: V;
    onChange: (value: V) => void;
}) {
    return (
        <fieldset className="grid auto-cols-fr grid-flow-col gap-1 rounded-xl bg-muted p-1">
            <legend className="sr-only">{label}</legend>
            {options.map((option) => (
                <label
                    key={option.value}
                    className={cn(
                        'relative flex min-h-12 cursor-pointer flex-col items-center justify-center gap-0.5 rounded-lg px-2 py-2 text-center text-base text-muted-foreground transition-colors duration-fast ease-out',
                        'has-checked:bg-card has-checked:font-semibold has-checked:text-foreground has-checked:shadow-raised',
                        'has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-ring',
                    )}
                >
                    <input
                        type="radio"
                        {...(name === undefined ? {} : { name })}
                        value={option.value}
                        checked={option.value === value}
                        onChange={() => onChange(option.value)}
                        // Hidden but kept for the arrows and the form: without its own drawing, so the browser paints no
                        // dot of the native radio in the middle of the option.
                        className="sr-only appearance-none"
                    />
                    {option.label}
                    {option.hint !== undefined && (
                        <span className="text-meta font-normal text-muted-foreground">
                            {option.hint}
                        </span>
                    )}
                </label>
            ))}
        </fieldset>
    );
}
