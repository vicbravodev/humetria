import type { LucideIcon } from 'lucide-react';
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
 * accent, or in the tone of what it holds.
 */
export default function IconTile({
    icon: Icon,
    tone = 'accent',
}: {
    icon: LucideIcon;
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
            <Icon className="size-5" />
        </span>
    );
}
