import Combobox from '@/components/humetria/combobox';
import CountTabs from '@/components/humetria/count-tabs';
import SearchField from '@/components/humetria/search-field';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { useVacancyFilters } from '@/hooks/use-vacancy-filters';
import { VACANCY_TABS, vacancyQuery } from '@/lib/recruitment/vacancies';
import { serverSource } from '@/lib/server-options';
import { centers } from '@/routes/tenant/recruitment/options';
import { index } from '@/routes/tenant/recruitment/vacancies';
import type { VacancyListFilters, VacancyTab } from '@/types';

const ALL_CENTERS = { value: '', label: 'Todos los centros' };

/** Narrows the vacancies: a search by title and a center on one side, a tab per state with how many it holds on the other. */
export default function VacanciesToolbar({
    filters,
    counts,
}: {
    filters: VacancyListFilters & { tab: VacancyTab };
    counts: Record<VacancyTab, number>;
}) {
    const tenantSlug = useTenantSlug();
    const { text, type, filter } = useVacancyFilters(tenantSlug, filters);

    return (
        <div className="flex flex-wrap items-center justify-between gap-4">
            <div
                role="search"
                className="flex flex-[1_1_520px] flex-wrap items-center gap-3"
            >
                <SearchField
                    label="Buscar por puesto"
                    value={text}
                    onChange={type}
                    className="flex-[1_1_260px] sm:max-w-80"
                />
                <div className="flex-[1_1_220px] sm:max-w-64">
                    <Combobox
                        id="filter-center"
                        name="center"
                        source={serverSource(centers.url(tenantSlug), [
                            ALL_CENTERS,
                        ])}
                        defaultValue={filters.center ?? ALL_CENTERS}
                        placeholder="Todos los centros"
                        onChange={(option) =>
                            filter({
                                center: option.value === '' ? null : option,
                            })
                        }
                    />
                </div>
            </div>
            <CountTabs
                label="Estado de las vacantes"
                tabs={VACANCY_TABS.map(({ tab, label }) => ({
                    label,
                    count: counts[tab],
                    active: filters.tab === tab,
                    href: index.url(tenantSlug, {
                        query: vacancyQuery({ ...filters, tab }),
                    }),
                }))}
            />
        </div>
    );
}
