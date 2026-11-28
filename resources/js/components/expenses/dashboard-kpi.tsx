import type { ReactNode } from 'react';
import { pesosText } from '@/lib/expenses/pesos';
import { cn } from '@/lib/utils';

/**
 * A KPI of the Resumen de Gastos in its card: what it is, how it moved (or «hoy»), the amount on one line with a small
 * «MXN», a small chart and a line that says how it is counted. The amount shrinks with its card, never out of it.
 */
export default function DashboardKpi({
    title,
    aside,
    value,
    chart,
    children,
}: {
    title: string;
    aside: { text: string; muted?: boolean } | null;
    value: string;
    chart: ReactNode;
    children: ReactNode;
}) {
    return (
        <div className="@container flex min-w-0 flex-col gap-2 card p-6">
            <div className="flex flex-wrap items-baseline justify-between gap-x-2 gap-y-1">
                <h3 className="text-caption text-muted-foreground uppercase">
                    {title}
                </h3>
                {aside !== null && (
                    <span
                        className={cn(
                            'text-meta whitespace-nowrap tabular-nums',
                            aside.muted === true
                                ? 'text-muted-foreground'
                                : 'text-foreground',
                        )}
                    >
                        {aside.text}
                    </span>
                )}
            </div>
            <p className="text-[min(26px,8cqi)] leading-8 font-semibold whitespace-nowrap tabular-nums">
                {pesosText(value)}
                {' '}
                <span className="text-meta font-normal text-muted-foreground">
                    MXN
                </span>
            </p>
            {chart}
            <p className="text-meta text-muted-foreground">{children}</p>
        </div>
    );
}
