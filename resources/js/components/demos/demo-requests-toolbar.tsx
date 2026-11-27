import CountTabs from '@/components/humetria/count-tabs';
import SearchField from '@/components/humetria/search-field';
import { useQueryFilters } from '@/hooks/use-query-filters';
import { DEMO_VIEWS, demoFiltersQuery } from '@/lib/demo-requests';
import { index } from '@/routes/demo-requests';
import type { DemoFilters, DemoView } from '@/types';

/** Narrows the requests: text in the name, company or email, and where they stand, each tab with how many it holds. */
export default function DemoRequestsToolbar({
    filters,
    counts,
}: {
    filters: DemoFilters;
    counts: Record<DemoView, number>;
}) {
    const { text, type } = useQueryFilters(
        index.url(),
        filters,
        demoFiltersQuery,
    );

    return (
        <div role="search" className="flex flex-wrap items-center gap-3">
            <SearchField
                label="Buscar por nombre, empresa o correo"
                value={text}
                onChange={type}
                className="w-full md:w-[380px]"
            />
            <CountTabs
                label="Estado de las solicitudes"
                tabs={DEMO_VIEWS.map((view) => ({
                    label: view.label,
                    count: counts[view.value],
                    href: index.url({
                        query: demoFiltersQuery({
                            ...filters,
                            status: view.value,
                        }),
                    }),
                    active: filters.status === view.value,
                }))}
            />
        </div>
    );
}
