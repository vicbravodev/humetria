import { useQueryFilters } from '@/hooks/use-query-filters';
import { privacyQuery } from '@/lib/recruitment/privacy';
import { index } from '@/routes/tenant/recruitment/privacy';
import type { PrivacyTab } from '@/types';

/** The filters of «Privacidad»: see useQueryFilters. */
export function usePrivacyFilters(
    tenantSlug: string,
    filters: { q: string; tab: PrivacyTab },
) {
    return useQueryFilters(index.url(tenantSlug), filters, privacyQuery);
}
