import type { ReactNode } from 'react';

/** One figure of the summary of results (design system: KpiCard): what it is, the figure, its bar and a note. */
export default function KpiCard({
    label,
    value,
    note,
    meter,
    children,
}: {
    label: string;
    value: string;
    note: string;
    meter?: ReactNode;
    children?: ReactNode;
}) {
    return (
        <div className="flex min-w-0 flex-col gap-2 card p-5 sm:p-6">
            <p className="text-meta text-muted-foreground">{label}</p>
            <p className="text-[32px] leading-10 font-semibold tracking-[-0.02em] tabular-nums">
                {value}
            </p>
            {meter}
            <p className="text-sm text-muted-foreground">{note}</p>
            {children}
        </div>
    );
}
