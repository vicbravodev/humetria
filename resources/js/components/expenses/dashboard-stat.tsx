import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';

/** One number of the dashboard in its card: what it is, the number, and a line that says how it is counted. */
export default function DashboardStat({
    icon: Icon,
    title,
    value,
    lead = false,
    children,
}: {
    icon: LucideIcon;
    title: string;
    value: string;
    lead?: boolean;
    children: ReactNode;
}) {
    return (
        <div className="flex flex-col gap-3 card p-6">
            <p className="flex items-center gap-2 text-sm font-medium text-muted-foreground">
                <Icon aria-hidden className="size-4" />
                {title}
            </p>
            <p
                className={
                    lead
                        ? 'text-[40px] leading-[48px] font-semibold tracking-[-0.03em] tabular-nums'
                        : 'text-[32px] leading-10 font-semibold tracking-[-0.02em] tabular-nums'
                }
            >
                {value}
            </p>
            <p className="text-meta text-muted-foreground">{children}</p>
        </div>
    );
}
