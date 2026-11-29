import CountTabs from '@/components/humetria/count-tabs';
import SearchField from '@/components/humetria/search-field';
import { useQueryFilters } from '@/hooks/use-query-filters';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { boardQuery, PIPELINE_VIEWS } from '@/lib/recruitment/pipeline';
import { show } from '@/routes/tenant/recruitment/vacancies';
import type { PipelineQuery, PipelineView } from '@/types';

/** A search by the candidate's name on one side, the views with how many each holds on the other. */
export default function PipelineToolbar({
    vacancyId,
    query,
    counts,
    searchable,
}: {
    vacancyId: string;
    /** Only whoever reviews candidates searches them by name. */
    searchable: boolean;
    query: PipelineQuery;
    counts: Record<PipelineView, number>;
}) {
    const route = { tenant: useTenantSlug(), vacancy: vacancyId };
    const url = show.url(route);
    // A new search or view starts every lane again at its first cards.
    const { text, type } = useQueryFilters(url, query, (next) =>
        boardQuery({ ...next, page: 1 }),
    );

    return (
        <div className="flex flex-wrap items-center justify-between gap-4">
            {searchable && (
                <div role="search" className="flex-[1_1_260px] sm:max-w-80">
                    <SearchField
                        label="Buscar candidato"
                        value={text}
                        onChange={type}
                    />
                </div>
            )}
            <CountTabs
                label="Postulaciones de la vacante"
                tabs={PIPELINE_VIEWS.map(({ view, label }) => ({
                    label,
                    count: counts[view],
                    active: query.view === view,
                    href: show.url(route, {
                        query: boardQuery({
                            ...query,
                            view,
                            knockout: false,
                            page: 1,
                        }),
                    }),
                }))}
            />
        </div>
    );
}
