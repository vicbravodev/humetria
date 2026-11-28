import { useState } from 'react';
import { switchKnob, switchTrack } from '@/lib/switch';

/**
 * A setting turned on or off inside a form: its name and one sentence of what it does at the left, the switch at the right.
 * It sends `1` or `0` under `name`, so turning it off is said too. With `checked` the form holds it; without, it holds itself.
 */
export default function SwitchField({
    id,
    name,
    label,
    hint,
    defaultChecked = false,
    checked,
    onCheckedChange,
}: {
    id: string;
    name: string;
    label: string;
    hint: string;
    defaultChecked?: boolean;
    checked?: boolean;
    onCheckedChange?: (checked: boolean) => void;
}) {
    const [own, setOwn] = useState(defaultChecked);
    const on = checked ?? own;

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
                    setOwn(!on);
                    onCheckedChange?.(!on);
                }}
                className={switchTrack(on)}
            >
                <span aria-hidden className={switchKnob(on)} />
            </button>
        </div>
    );
}
