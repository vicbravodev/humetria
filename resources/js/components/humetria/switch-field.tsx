import { useState } from 'react';
import { switchKnob, switchTrack } from '@/lib/switch';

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
    onCheckedChange,
}: {
    id: string;
    name: string;
    label: string;
    hint: string;
    defaultChecked: boolean;
    /** Called in the click itself, so whatever needs a person's gesture (the browser's permission) may run there. */
    onCheckedChange?: ((on: boolean) => void) | undefined;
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
                onClick={() => {
                    setOn(!on);
                    onCheckedChange?.(!on);
                }}
                className={switchTrack(on)}
            >
                <span aria-hidden className={switchKnob(on)} />
            </button>
        </div>
    );
}
