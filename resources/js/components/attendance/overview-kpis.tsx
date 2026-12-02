import OverviewKpiLink from '@/components/attendance/overview-kpi-link';
import OverviewKpiParts from '@/components/attendance/overview-kpi-parts';
import KpiCard from '@/components/humetria/kpi-card';
import ProgressBar from '@/components/humetria/progress-bar';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { overviewQuery } from '@/lib/attendance/overview';
import { overviewKpis } from '@/lib/attendance/overview-kpis';
import { index } from '@/routes/tenant/attendance';
import type { AttendanceOverviewProps, OverviewView } from '@/types';

/**
 * «La semana» (board Resumen): three figures of the whole scope, never of one page of people. What waits for a decision of
 * RH, the weeks confirmed and the overtime, each with its bar and, where a tab of the list holds it, the way to whom.
 */
export default function OverviewKpis({
    week,
    center,
    counts,
    pendingCorrections,
    offlineNeedsReview,
    hours,
}: Pick<
    AttendanceOverviewProps,
    | 'week'
    | 'center'
    | 'counts'
    | 'pendingCorrections'
    | 'offlineNeedsReview'
    | 'hours'
>) {
    const tenantSlug = useTenantSlug();
    const { resolve, confirmed, overtime } = overviewKpis({
        over: week.over,
        counts,
        pendingCorrections,
        offlineNeedsReview,
        hours,
    });
    const tab = (status: OverviewView): string =>
        index(tenantSlug, {
            query: overviewQuery({
                q: '',
                status,
                week: week.start,
                center: center?.id ?? '',
            }),
        }).url;

    return (
        <section
            aria-labelledby="la-semana"
            className="@container flex flex-col gap-3"
        >
            <h2 id="la-semana" className="text-h3">
                La semana
            </h2>
            <div className="grid grid-cols-1 gap-4 @xl:grid-cols-3">
                <KpiCard
                    label="Por resolver"
                    value={<span className="ph-mask">{resolve.total}</span>}
                    note={<span className="ph-mask">{resolve.note}</span>}
                >
                    <OverviewKpiParts parts={resolve.parts} />
                </KpiCard>
                <KpiCard
                    label="Semanas confirmadas"
                    value={<span className="ph-mask">{confirmed.value}</span>}
                    meter={
                        <ProgressBar
                            value={confirmed.done}
                            max={confirmed.all}
                            label="Semanas confirmadas"
                        />
                    }
                    note={<span className="ph-mask">{confirmed.note}</span>}
                >
                    {counts.pending > 0 && (
                        <OverviewKpiLink href={tab('pending')}>
                            Ver quiénes faltan
                        </OverviewKpiLink>
                    )}
                </KpiCard>
                <KpiCard
                    label="Tiempo extra"
                    value={<span className="ph-mask">{overtime.value}</span>}
                    note={<span className="ph-mask">{overtime.note}</span>}
                >
                    <OverviewKpiParts parts={overtime.parts} />
                    {counts.at_risk > 0 && (
                        <OverviewKpiLink href={tab('at_risk')}>
                            Ver topes en riesgo
                        </OverviewKpiLink>
                    )}
                </KpiCard>
            </div>
        </section>
    );
}
