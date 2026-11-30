import { router } from '@inertiajs/react';
import Combobox from '@/components/humetria/combobox';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { serverSource } from '@/lib/server-options';
import { metrics } from '@/routes/tenant/recruitment';
import { areas, centers } from '@/routes/tenant/recruitment/options';
import type { RecruitmentMetricsProps } from '@/types';

const ALL_CENTERS = { value: '', label: 'Todos los centros' };
const ALL_AREAS = { value: '', label: 'Todas las áreas' };

/** Center, area of the vacancy and period: each choice asks the server again, and the address keeps it. */
export default function MetricsFilters({
    filters,
    periods,
}: Pick<RecruitmentMetricsProps, 'filters' | 'periods'>) {
    const tenantSlug = useTenantSlug();
    const query = {
        center: filters.center?.value ?? '',
        area: filters.area ?? '',
        period: filters.period,
    };
    const go = (change: Partial<typeof query>) => {
        const next = { ...query, ...change };
        router.get(
            metrics.url(tenantSlug, {
                query: {
                    center: next.center === '' ? undefined : next.center,
                    area: next.area === '' ? undefined : next.area,
                    period: next.period,
                },
            }),
            {},
            { preserveScroll: true },
        );
    };
    const field = 'w-full sm:w-60';

    return (
        <div
            role="group"
            aria-label="Filtros de las métricas"
            className="flex flex-wrap gap-3"
        >
            <div className={field}>
                <label htmlFor="metrics-center" className="sr-only">
                    Centro de trabajo
                </label>
                <Combobox
                    id="metrics-center"
                    name="center"
                    source={serverSource(centers.url(tenantSlug), [
                        ALL_CENTERS,
                    ])}
                    defaultValue={filters.center ?? ALL_CENTERS}
                    placeholder="Todos los centros"
                    onChange={(option) => go({ center: option.value })}
                />
            </div>
            <div className={field}>
                <label htmlFor="metrics-area" className="sr-only">
                    Área
                </label>
                <Combobox
                    id="metrics-area"
                    name="area"
                    source={serverSource(areas.url(tenantSlug), [ALL_AREAS])}
                    defaultValue={
                        filters.area === null
                            ? ALL_AREAS
                            : { value: filters.area, label: filters.area }
                    }
                    placeholder="Todas las áreas"
                    onChange={(option) => go({ area: option.value })}
                />
            </div>
            <div className={field}>
                <label htmlFor="metrics-period" className="sr-only">
                    Periodo
                </label>
                <Combobox
                    id="metrics-period"
                    name="period"
                    source={{ options: periods }}
                    defaultValue={periods.find(
                        (one) => one.value === filters.period,
                    )}
                    placeholder="Periodo"
                    onChange={(option) => go({ period: option.value })}
                />
            </div>
        </div>
    );
}
