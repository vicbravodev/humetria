import CountTabs from '@/components/humetria/count-tabs';
import Pagination from '@/components/humetria/pagination';
import SearchField from '@/components/humetria/search-field';
import SurveyPhoneList from '@/components/surveys/list/survey-phone-list';
import SurveyTable from '@/components/surveys/list/survey-table';
import { useQueryFilters } from '@/hooks/use-query-filters';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { surveyListQuery } from '@/lib/surveys/list-text';
import { index } from '@/routes/tenant/surveys';
import type { Paginated, SurveyRow, SurveyTab } from '@/types';

const TABS: { tab: SurveyTab; label: string }[] = [
    { tab: 'all', label: 'Todas' },
    { tab: 'mine', label: 'Mías' },
    { tab: 'shared', label: 'Compartidas contigo' },
];

/** Every survey the person sees: the tabs with their counts, the search, then a page of them. */
export default function SurveyList({
    surveys,
    filters,
    tabs,
}: {
    surveys: Paginated<SurveyRow>;
    filters: { q: string; tab: SurveyTab };
    tabs: Record<SurveyTab, number>;
}) {
    const tenantSlug = useTenantSlug();
    const search = useQueryFilters(
        index.url(tenantSlug),
        filters,
        surveyListQuery,
    );

    return (
        <section className="flex flex-col gap-4" aria-labelledby="todas">
            <h2 id="todas" className="sr-only">
                Todas las encuestas
            </h2>
            <div className="flex flex-wrap items-center justify-between gap-3">
                <CountTabs
                    label="Qué encuestas ver"
                    tabs={TABS.map(({ tab, label }) => ({
                        label,
                        count: tabs[tab],
                        href: index.url(tenantSlug, {
                            query: surveyListQuery({ ...filters, tab }),
                        }),
                        active: filters.tab === tab,
                    }))}
                />
                <SearchField
                    label="Buscar encuesta"
                    value={search.text}
                    onChange={search.type}
                    className="w-full sm:max-w-[320px]"
                />
            </div>
            {surveys.data.length === 0 ? (
                <p className="card px-6 py-8 text-center text-muted-foreground">
                    Ninguna encuesta coincide con «{filters.q}».
                </p>
            ) : (
                <>
                    <SurveyTable surveys={surveys.data} />
                    <SurveyPhoneList surveys={surveys.data} />
                </>
            )}
            <Pagination page={surveys} label="Páginas de encuestas" />
        </section>
    );
}
