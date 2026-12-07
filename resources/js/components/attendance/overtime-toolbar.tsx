import CountTabs from '@/components/humetria/count-tabs';
import SearchField from '@/components/humetria/search-field';
import { useQueryFilters } from '@/hooks/use-query-filters';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { overtimeQuery } from '@/lib/attendance/overtime';
import { index } from '@/routes/tenant/attendance/overtime';
import type { OvertimeTab } from '@/types';

const TABS: { tab: OvertimeTab; label: string }[] = [
    { tab: 'pending', label: 'Pendientes' },
    { tab: 'decided', label: 'Decididas' },
];

/** Pendientes and Decididas with their counts, and the search by name: each a visit to the same page, the tab keeping the search. */
export default function OvertimeToolbar({
    tab,
    search,
    counts,
}: {
    tab: OvertimeTab;
    search: string;
    counts: Record<OvertimeTab, number>;
}) {
    const tenantSlug = useTenantSlug();
    const { text, type } = useQueryFilters(
        index.url(tenantSlug),
        { q: search, tab },
        overtimeQuery,
    );

    return (
        <div className="flex flex-wrap items-center justify-between gap-4">
            <CountTabs
                label="Estado de las horas extra"
                tabs={TABS.map((each) => ({
                    label: each.label,
                    count: counts[each.tab],
                    href: index(tenantSlug, {
                        query: overtimeQuery({ q: search, tab: each.tab }),
                    }),
                    active: tab === each.tab,
                }))}
            />
            <SearchField
                label="Buscar persona"
                value={text}
                onChange={type}
                className="w-full sm:max-w-[320px]"
            />
        </div>
    );
}
