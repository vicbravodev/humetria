import type { MetricsKpi as Kpi } from '@/types';

/** One figure of Métricas, with how it is calculated under it. */
export default function MetricsKpi({ kpi }: { kpi: Kpi }) {
    return (
        <section className="flex flex-col gap-1.5 card p-6">
            <h2 className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                {kpi.label}
            </h2>
            <p className="text-4xl font-semibold tabular-nums">{kpi.value}</p>
            <p className="text-sm text-muted-foreground">{kpi.definition}</p>
        </section>
    );
}
