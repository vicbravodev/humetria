import CountTabs from '@/components/humetria/count-tabs';
import SearchField from '@/components/humetria/search-field';
import { useRequisitionFilters } from '@/hooks/use-requisition-filters';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import {
    REQUISITION_TABS,
    requisitionQuery,
} from '@/lib/recruitment/requisitions';
import { index } from '@/routes/tenant/recruitment/requisitions';
import type { RequisitionTab } from '@/types';

/** Narrows the queue: a search by job or by who asked on one side, a tab per state with how many it holds on the other. */
export default function RequisitionsToolbar({
    filters,
    counts,
}: {
    filters: { q: string; tab: RequisitionTab };
    counts: Record<RequisitionTab, number>;
}) {
    const tenantSlug = useTenantSlug();
    const { text, type } = useRequisitionFilters(tenantSlug, filters);

    return (
        <div className="flex flex-wrap items-center justify-between gap-4">
            <div role="search" className="flex-[1_1_260px] sm:max-w-80">
                <SearchField
                    label="Buscar por puesto o jefe"
                    value={text}
                    onChange={type}
                />
            </div>
            <CountTabs
                label="Estado de las requisiciones"
                byAction
                tabs={REQUISITION_TABS.map(({ tab, label, needsAction }) => ({
                    label,
                    count: counts[tab],
                    active: filters.tab === tab,
                    needsAction,
                    href: index.url(tenantSlug, {
                        query: requisitionQuery({ ...filters, tab }),
                    }),
                }))}
            />
        </div>
    );
}
