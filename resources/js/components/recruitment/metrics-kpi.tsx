import KpiCard from '@/components/humetria/kpi-card';
import type { MetricsKpi as Kpi } from '@/types';

/** One figure of Métricas, with how it is calculated under it. */
export default function MetricsKpi({ kpi }: { kpi: Kpi }) {
    return (
        <KpiCard label={kpi.label} value={kpi.value} note={kpi.definition} />
    );
}
