import { useQueryFilters } from '@/hooks/use-query-filters';
import { requisitionQuery } from '@/lib/recruitment/requisitions';
import { index } from '@/routes/tenant/recruitment/requisitions';
import type { RequisitionTab } from '@/types';

/** The filters of the queue of requisitions: see useQueryFilters. */
export function useRequisitionFilters(
    tenantSlug: string,
    filters: { q: string; tab: RequisitionTab },
) {
    return useQueryFilters(index.url(tenantSlug), filters, requisitionQuery);
}
