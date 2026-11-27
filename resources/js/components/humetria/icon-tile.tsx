import type { LucideIcon } from 'lucide-react';
import { cn } from '@/lib/utils';

/**
 * An icon on its soft square (pantallas: Panel, Centros): what a row or a card is about, before its title. In the tone of
 * the alto risk when the card holds who needs care now (Guía I), which the design system allows for urgency.
 */
export default function IconTile({
    icon: Icon,
    urgent = false,
}: {
    icon: LucideIcon;
    urgent?: boolean;
}) {
    return (
        <span
            aria-hidden
            className={cn(
                'flex size-10 shrink-0 items-center justify-center rounded-lg',
                urgent
                    ? 'bg-risk-alto-bg text-risk-alto-fg'
                    : 'bg-accent text-primary',
            )}
        >
            <Icon className="size-5" />
        </span>
    );
}
