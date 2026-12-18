import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { options as areaOptions } from '@/routes/tenant/areas';
import { options as jobGradeOptions } from '@/routes/tenant/job-grades';
import { options as managerOptions } from '@/routes/tenant/org-chart/people';
import { options as workCenterOptions } from '@/routes/tenant/work-centers';
import type { EmployeeChoices } from '@/types';

/** What the employee form chooses from: the company's routes that search its lists, with the page's fixed catalogs. */
export function useEmployeeChoices(
    catalogs: Pick<
        EmployeeChoices,
        'genders' | 'staffGroups' | 'states' | 'curpDue'
    >,
): EmployeeChoices {
    const tenantSlug = useTenantSlug();

    return {
        workCentersUrl: workCenterOptions.url(tenantSlug),
        areasUrl: areaOptions.url(tenantSlug),
        managersUrl: managerOptions.url(tenantSlug),
        jobCategoriesUrl: jobGradeOptions.url({
            tenant: tenantSlug,
            field: 'category',
        }),
        jobLevelsUrl: jobGradeOptions.url({
            tenant: tenantSlug,
            field: 'level',
        }),
        ...catalogs,
    };
}
