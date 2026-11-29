import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';

/** A fact of the first screen as a chip: how long, until when. */
export default function IntroChip({
    icon: Icon,
    children,
}: {
    icon: LucideIcon;
    children: ReactNode;
}) {
    return (
        <span className="inline-flex pill-9 items-center gap-1.5 bg-muted pill-lead-4 text-base font-medium whitespace-nowrap pill-pad-3">
            <Icon aria-hidden="true" className="size-4 text-muted-foreground" />
            {children}
        </span>
    );
}
