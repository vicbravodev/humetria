import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

const TONES = {
    accent: 'bg-accent text-primary',
    // Who needs care now (Guía I), in the tone of the alto risk, which the design system allows for urgency.
    urgent: 'bg-risk-alto-bg text-risk-alto-fg',
    warning: 'bg-warning text-warning-foreground',
    // A file or a thing with nothing to do about it.
    muted: 'bg-muted text-muted-foreground',
};

/**
 * An icon on its soft square (pantallas: Panel, Centros): what a row or a card is about, before its title. 40 px, in the
 * accent, or in the tone of what it holds. `mark` takes a drawing of Humetría's own (a tool's ToolIcon) in place of a
 * lucide icon.
 */
export default function IconTile({
    icon: Icon,
    mark,
    tone = 'accent',
}: {
    icon?: LucideIcon;
    mark?: ReactNode;
    tone?: keyof typeof TONES;
}) {
    return (
        <span
            aria-hidden
            className={cn(
                'flex size-10 shrink-0 items-center justify-center rounded-lg',
                TONES[tone],
            )}
        >
            {mark ?? (Icon !== undefined && <Icon className="size-5" />)}
        </span>
    );
}
