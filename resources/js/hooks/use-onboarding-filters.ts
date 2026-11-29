import { useQueryFilters } from '@/hooks/use-query-filters';
import { onboardingQuery } from '@/lib/hiring/onboarding-files';
import { index } from '@/routes/tenant/onboarding';
import type { OnboardingTab } from '@/types';

/** The filters of «Ingresos»: see useQueryFilters. */
export function useOnboardingFilters(
    tenantSlug: string,
    filters: { q: string; tab: OnboardingTab },
) {
    return useQueryFilters(index.url(tenantSlug), filters, onboardingQuery);
}
