import { useQueryFilters } from '@/hooks/use-query-filters';
import { vacancyQuery } from '@/lib/recruitment/vacancies';
import { index } from '@/routes/tenant/recruitment/vacancies';
import type { VacancyListFilters, VacancyTab } from '@/types';

/** The filters of the list of vacancies: see useQueryFilters. */
export function useVacancyFilters(
    tenantSlug: string,
    filters: VacancyListFilters & { tab: VacancyTab },
) {
    return useQueryFilters(index.url(tenantSlug), filters, vacancyQuery);
}
