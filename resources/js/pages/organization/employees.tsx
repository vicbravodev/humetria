import { Head, usePage } from '@inertiajs/react';
import CreateEmployeeSheet from '@/components/organization/create-employee-sheet';
import PlanLimitNotice from '@/components/humetria/plan-limit-notice';
import Pagination from '@/components/humetria/pagination';
import EmployeesActions from '@/components/organization/employees-actions';
import EmployeesEmpty from '@/components/organization/employees-empty';
import EmployeesNotice from '@/components/organization/employees-notice';
import EmployeesTable from '@/components/organization/employees-table';
import EmployeesToolbar from '@/components/organization/employees-toolbar';
import UnionEmployeesTable from '@/components/organization/union-employees-table';
import PageHeader from '@/components/humetria/page-header';
import { useIsUnion } from '@/hooks/use-is-union';
import { atLimit } from '@/lib/limits';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import {
    employeeQuery,
    headcountText,
    unionHeadcountText,
} from '@/lib/employees';
import { options as areaOptions } from '@/routes/tenant/areas';
import { options as jobGradeOptions } from '@/routes/tenant/job-grades';
import { options as managerOptions } from '@/routes/tenant/org-chart/people';
import { options as workCenterOptions } from '@/routes/tenant/work-centers';
import type {
    ChoiceOption,
    EmployeeCounts,
    EmployeeFilters,
    EmployeeRow,
    Paginated,
    PlanLimit,
} from '@/types';

export default function Employees({
    employees,
    counts,
    plan_limit: planLimit,
    signup_waiting: signupWaiting,
    filters,
    genders,
    staff_groups,
    states,
}: {
    employees: Paginated<EmployeeRow>;
    counts: EmployeeCounts;
    plan_limit: PlanLimit | null;
    signup_waiting: number;
    filters: EmployeeFilters;
    genders: ChoiceOption[];
    staff_groups: ChoiceOption[];
    states: ChoiceOption[];
}) {
    // Always set here: this page only exists inside a company.
    const tenantSlug = useTenantSlug();
    const union = useIsUnion();
    const { tenant } = usePage().props;
    const choices = {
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
        genders,
        staffGroups: staff_groups,
        states,
    };
    // The Bajas tab alone is not a search: it gets its own empty state.
    const filtered =
        Object.keys(employeeQuery({ ...filters, status: 'active' })).length > 0;

    return (
        <>
            <Head title="Empleados" />
            <div className="flex w-full flex-col gap-8 px-4 py-6 md:px-10 md:py-8">
                <PageHeader
                    title="Empleados"
                    description={
                        union
                            ? unionHeadcountText(counts.active)
                            : headcountText(counts)
                    }
                >
                    <EmployeesActions
                        choices={choices}
                        limit={planLimit}
                        signupWaiting={signupWaiting}
                    />
                </PageHeader>
                <PlanLimitNotice
                    limit={planLimit}
                    what="personas"
                    noun={{ singular: 'persona', plural: 'personas' }}
                />
                {!union && counts.without_email > 0 && (
                    <EmployeesNotice
                        filters={filters}
                        count={counts.without_email}
                    />
                )}
                <EmployeesToolbar filters={filters} counts={counts} />
                {employees.data.length === 0 ? (
                    <EmployeesEmpty
                        filtered={filtered}
                        inactive={filters.status === 'inactive'}
                        create={
                            tenant?.can.manage_organization === true ? (
                                <CreateEmployeeSheet
                                    choices={choices}
                                    full={atLimit(planLimit)}
                                />
                            ) : undefined
                        }
                    />
                ) : union ? (
                    <UnionEmployeesTable
                        employees={employees.data}
                        choices={choices}
                    />
                ) : (
                    <EmployeesTable
                        employees={employees.data}
                        choices={choices}
                    />
                )}
                <Pagination page={employees} label="Páginas de empleados" />
            </div>
        </>
    );
}
