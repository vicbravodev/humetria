import CountTabs from '@/components/humetria/count-tabs';
import SearchField from '@/components/humetria/search-field';
import { useQueryFilters } from '@/hooks/use-query-filters';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { EXPENSE_QUEUE_TABS, expenseQueueQuery } from '@/lib/expenses/queue';
import { index } from '@/routes/tenant/expenses/requests';
import type { ExpenseQueueTab } from '@/types';

/** Narrows the requests: a tab per state with how many it holds, and a search by the name of who asked. */
export default function RequestsToolbar({
    filters,
    counts,
}: {
    filters: { tab: ExpenseQueueTab; q: string };
    counts: Record<ExpenseQueueTab, number>;
}) {
    const tenantSlug = useTenantSlug();
    const { text, type } = useQueryFilters(
        index.url(tenantSlug),
        filters,
        expenseQueueQuery,
    );

    return (
        <div className="flex flex-wrap items-center justify-between gap-4">
            <SearchField
                label="Buscar por nombre"
                value={text}
                onChange={type}
                className="w-full sm:max-w-[320px]"
            />
            <CountTabs
                label="Estado de las solicitudes"
                tabs={EXPENSE_QUEUE_TABS.map(({ tab, label }) => ({
                    label,
                    count: counts[tab],
                    active: filters.tab === tab,
                    href: index.url(tenantSlug, {
                        query: expenseQueueQuery({ ...filters, tab }),
                    }),
                }))}
            />
        </div>
    );
}
