import { useState } from 'react';
import { cn } from '@/lib/utils';

/**
 * A setting turned on or off inside a form: its name and one sentence of what it does at the left, the switch at the right.
 * It sends `1` or `0` under `name`, so turning it off is said too.
 */
export default function SwitchField({
    id,
    name,
    label,
    hint,
    defaultChecked,
}: {
    id: string;
    name: string;
    label: string;
    hint: string;
    defaultChecked: boolean;
}) {
    const [on, setOn] = useState(defaultChecked);

    return (
        <div className="flex items-start justify-between gap-4">
            <div className="flex flex-col gap-0.5">
                <span id={id} className="text-sm font-medium">
                    {label}
                </span>
                <span
                    id={`${id}-hint`}
                    className="text-caption text-muted-foreground"
                >
                    {hint}
                </span>
            </div>
            <input type="hidden" name={name} value={on ? '1' : '0'} />
            <button
                type="button"
                role="switch"
                aria-checked={on}
                aria-labelledby={id}
                aria-describedby={`${id}-hint`}
                onClick={() => setOn(!on)}
                className={cn(
                    'touch-hit relative inline-flex h-6 w-11 shrink-0 items-center rounded-full border-2 border-transparent transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring',
                    on ? 'bg-primary' : 'bg-input',
                )}
            >
                <span
                    aria-hidden
                    className={cn(
                        'inline-block size-5 rounded-full bg-background shadow-raised transition-transform',
                        on ? 'translate-x-5' : 'translate-x-0',
                    )}
                />
            </button>
        </div>
    );
}
