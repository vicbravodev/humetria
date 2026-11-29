import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

const TONES = {
    // On the page, the palette or a button.
    muted: 'border-input bg-muted text-muted-foreground',
    // On a tooltip, which is foreground: the key turns over to stay a key.
    inverse: 'border-transparent bg-background text-foreground',
} as const;

/**
 * A key of the keyboard (⌘K, Esc, ↵): 20 px with the radius of a mark, in caption (Kbd.md). It only shows what the
 * keyboard does; a screen reader hears the action, so the caller hides it where it repeats the action's name.
 */
export default function Kbd({
    children,
    tone = 'muted',
    className,
}: {
    children: ReactNode;
    tone?: keyof typeof TONES;
    /** Where it sits (a margin, hidden on a phone), never its look. */
    className?: string;
}) {
    return (
        <kbd
            data-slot="kbd"
            className={cn(
                'inline-flex h-5 min-w-5 shrink-0 items-center justify-center rounded-mark border px-1 font-sans text-caption [&_svg]:size-3',
                TONES[tone],
                className,
            )}
        >
            {children}
        </kbd>
    );
}
