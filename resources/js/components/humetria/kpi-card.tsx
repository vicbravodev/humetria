import type { CSSProperties, ReactNode } from 'react';
import { cn } from '@/lib/utils';

/**
 * A key figure (design system: KpiCard): its label in caption, the figure in kpi with tabular figures and a note that
 * says what it means. At most three on a screen, and no green or red trend arrows: the note explains the number.
 */
export default function KpiCard({
    label,
    value,
    note,
    meter,
    className,
    style,
    children,
}: {
    label: ReactNode;
    /** The figure as it reads; a node, so a report can show its count on screen and the final figure on paper. */
    value: ReactNode;
    note?: ReactNode;
    /** A bar right under the figure, for a share. */
    meter?: ReactNode;
    className?: string;
    style?: CSSProperties;
    /** What follows the note: a breakdown, the way into the list behind the figure. */
    children?: ReactNode;
}) {
    return (
        <div
            data-slot="kpi-card"
            className={cn('flex flex-col gap-2 card p-6', className)}
            style={style}
        >
            <p className="text-caption font-medium tracking-[0.02em] text-muted-foreground uppercase">
                {label}
            </p>
            <p className="text-kpi tabular-nums">{value}</p>
            {meter}
            {note !== undefined && (
                <p className="text-sm text-muted-foreground">{note}</p>
            )}
            {children}
        </div>
    );
}
