import { X } from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

/**
 * Something chosen in a field (a work center, a person, a level), or that a group holds, as a 32 px chip in the accent:
 * what goes before the name (the initials of a person, an icon), the name, and «Quitar» when it can be taken out, 24 px
 * to the eye and 44 px to the finger (`touch-hit`). `children` carries what the form sends with it, like a hidden input.
 * Always inside a list (`ul`).
 */
export default function ChosenChip({
    label,
    leading,
    removeLabel,
    onRemove,
    children,
}: {
    label: string;
    leading?: ReactNode;
    /** What «Quitar» says to a screen reader: "Quitar a Ana Pérez". */
    removeLabel?: string;
    onRemove?: () => void;
    children?: ReactNode;
}) {
    return (
        <li
            data-slot="chosen-chip"
            className={cn(
                // A 32 px pill: what goes before and «Quitar», 24 px each, sit concentric with its round ends.
                'inline-flex pill-8 max-w-full items-center gap-1.5 bg-accent text-caption text-primary',
                leading !== undefined && 'pill-lead-6',
                onRemove !== undefined && 'pill-trail-6',
            )}
        >
            {leading !== undefined && (
                <span className="flex size-6 shrink-0 items-center justify-center [&_svg]:size-3.5">
                    {leading}
                </span>
            )}
            {children}
            <span className="min-w-0 truncate">{label}</span>
            {onRemove !== undefined && (
                <button
                    type="button"
                    aria-label={removeLabel ?? `Quitar ${label}`}
                    onClick={onRemove}
                    className="touch-hit inline-flex size-6 shrink-0 items-center justify-center rounded-full transition-colors duration-fast ease-out hover:bg-card focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                >
                    <X aria-hidden className="size-3.5" />
                </button>
            )}
        </li>
    );
}
