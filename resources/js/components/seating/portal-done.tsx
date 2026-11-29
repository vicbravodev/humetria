import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import ToneTile from '@/components/humetria/tone-tile';

/**
 * What a Ley Silla screen says once its task is done (boards SillaEnviado and SillaAcuseHecho): an 80 px icon that comes in
 * (fade and a scale from 0.96 in 200 ms; only the fade with reduced motion), the title and the text, centered.
 */
export default function PortalDone({
    icon: Icon,
    title,
    children,
}: {
    icon: LucideIcon;
    title: string;
    children: ReactNode;
}) {
    return (
        <section
            role="status"
            className="flex flex-col items-center gap-4 text-center"
        >
            <ToneTile icon={Icon} size="portal" appear />
            <h1 className="text-title-portal text-balance">{title}</h1>
            <p className="max-w-xs text-lead text-muted-foreground">
                {children}
            </p>
        </section>
    );
}
