import { useQueryFilters } from '@/hooks/use-query-filters';
import { offerQuery } from '@/lib/recruitment/offers';
import { index } from '@/routes/tenant/recruitment/offers';
import type { OfferTab } from '@/types';

/** The filters of the list of offers: see useQueryFilters. */
export function useOfferFilters(
    tenantSlug: string,
    filters: { q: string; tab: OfferTab },
) {
    return useQueryFilters(index.url(tenantSlug), filters, offerQuery);
}
