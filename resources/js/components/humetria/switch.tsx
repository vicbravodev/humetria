import type { ComponentProps } from 'react';
import { switchKnob, switchTrack } from '@/lib/switch';
import { cn } from '@/lib/utils';

/**
 * A switch: the primary color with its knob at the right when on, grey with it at the left when off. A button with
 * `role="switch"`, so it can also be the submit of a small form that turns one thing on or off.
 */
export default function Switch({
    checked,
    className,
    ...props
}: ComponentProps<'button'> & { checked: boolean }) {
    return (
        <button
            type="button"
            role="switch"
            aria-checked={checked}
            {...props}
            className={cn(switchTrack(checked), className)}
        >
            <span aria-hidden className={switchKnob(checked)} />
        </button>
    );
}
