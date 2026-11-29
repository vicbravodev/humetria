import type { LucideIcon } from 'lucide-react';
import { cn } from '@/lib/utils';

export type Tone = 'accent' | 'warning' | 'blocked' | 'ok' | 'muted' | 'strong';

const TONES: Record<Tone, string> = {
    accent: 'bg-accent text-primary',
    warning: 'bg-warning text-warning-foreground',
    blocked: 'bg-risk-alto-bg text-risk-alto-fg',
    ok: 'bg-risk-bajo-bg text-risk-bajo-fg',
    muted: 'bg-muted text-muted-foreground',
    // The one that is done or found: the solid accent.
    strong: 'bg-primary text-primary-foreground',
};

const SIZES = {
    md: { box: 'size-12', icon: 'size-6' },
    lg: { box: 'size-16', icon: 'size-8' },
    // The answer of a screen of the portal (a mark taken, a state, a result): 80 px.
    portal: { box: 'size-20', icon: 'size-10' },
};

/**
 * An icon on its soft square, in the tone of what it says (boards P1 to P5): accent, a warning, a block, done, nothing to
 * do (`muted`) or done for good (`strong`). 48 px in a card, 64 px at the head of a screen of the panel, 80 px as the
 * answer of a screen of the portal. With `appear` it comes in once (a fade and a scale from 0.96 in 200 ms; only the fade
 * with reduced motion).
 */
export default function ToneTile({
    icon: Icon,
    tone = 'accent',
    size = 'md',
    appear = false,
}: {
    icon: LucideIcon;
    tone?: Tone;
    size?: keyof typeof SIZES;
    appear?: boolean;
}) {
    return (
        <span
            aria-hidden
            data-slot="tone-tile"
            className={cn(
                'flex shrink-0 items-center justify-center rounded-xl',
                SIZES[size].box,
                TONES[tone],
                appear &&
                    'animate-in duration-base ease-out fade-in zoom-in-96',
            )}
        >
            <Icon className={SIZES[size].icon} />
        </span>
    );
}
