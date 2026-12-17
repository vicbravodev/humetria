import { Head, usePage } from '@inertiajs/react';
import CreateEmployeeSheet from '@/components/organization/create-employee-sheet';
import PlanLimitNotice from '@/components/humetria/plan-limit-notice';
import Pagination from '@/components/humetria/pagination';
import EmployeesActions from '@/components/organization/employees-actions';
import EmployeesEmpty from '@/components/organization/employees-empty';
import EmployeesCurpNotice from '@/components/organization/employees-curp-notice';
import EmployeesNotice from '@/components/organization/employees-notice';
import EmployeesTable from '@/components/organization/employees-table';
import EmployeesToolbar from '@/components/organization/employees-toolbar';
import UnionEmployeesTable from '@/components/organization/union-employees-table';
import PageHeader from '@/components/humetria/page-header';
import { useEmployeeChoices } from '@/hooks/use-employee-choices';
import { useIsUnion } from '@/hooks/use-is-union';
import { atLimit } from '@/lib/limits';
import {
    employeeQuery,
    headcountText,
    unionHeadcountText,
} from '@/lib/employees';
import type {
    ChoiceOption,
    CurpDue,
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
    curp_due: curpDue,
}: {
    employees: Paginated<EmployeeRow>;
    counts: EmployeeCounts;
    plan_limit: PlanLimit | null;
    signup_waiting: number;
    filters: EmployeeFilters;
    genders: ChoiceOption[];
    staff_groups: ChoiceOption[];
    states: ChoiceOption[];
    curp_due: CurpDue | null;
}) {
    const union = useIsUnion();
    const { tenant } = usePage().props;
    const choices = useEmployeeChoices({
        genders,
        staffGroups: staff_groups,
        states,
        curpDue,
    });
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
                {!union && counts.without_curp > 0 && (
                    <EmployeesCurpNotice
                        filters={filters}
                        count={counts.without_curp}
                        due={curpDue}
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
                        withoutCurp={filters.without_curp}
                    />
                )}
                <Pagination page={employees} label="Páginas de empleados" />
            </div>
        </>
    );
}
