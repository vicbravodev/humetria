import { cn } from '@/lib/utils';

/** The track of a switch: the primary color when on, grey when off; dimmed while it cannot be moved. */
export function switchTrack(checked: boolean): string {
    return cn(
        'touch-hit relative inline-flex h-6 w-11 shrink-0 items-center rounded-full border-2 border-transparent transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring disabled:cursor-not-allowed disabled:opacity-50',
        checked ? 'bg-primary' : 'bg-input',
    );
}

/** The knob of a switch: at the right when on, at the left when off. */
export function switchKnob(checked: boolean): string {
    return cn(
        'inline-block size-5 rounded-full bg-background shadow-raised transition-transform',
        checked ? 'translate-x-5' : 'translate-x-0',
    );
}
