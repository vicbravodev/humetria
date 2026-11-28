import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import ToneTile from '@/components/humetria/tone-tile';
import type { Tone } from '@/components/humetria/tone-tile';

/**
 * What a screen of state says (a link that no longer works, a key that is done, nothing pending): an 80 px icon that comes in
 * (fade and a scale from 0.96 in 200 ms; only the fade with reduced motion), the title and the text, centered. Goes in a
 * `centered` frame, with its one action stuck to the bottom.
 */
export default function StateMessage({
    icon: Icon,
    tone = 'accent',
    title,
    role,
    children,
}: {
    icon: LucideIcon;
    tone?: Tone;
    title: string;
    /** `alert` for a problem, `status` for news the person waited for. */
    role?: 'alert' | 'status';
    children: ReactNode;
}) {
    return (
        <section
            role={role}
            data-slot="state-message"
            className="flex flex-col items-center gap-4 text-center"
        >
            <ToneTile icon={Icon} tone={tone} size="portal" appear />
            <h1 className="text-title-portal text-balance">{title}</h1>
            <div className="max-w-xs text-muted-foreground">{children}</div>
        </section>
    );
}
