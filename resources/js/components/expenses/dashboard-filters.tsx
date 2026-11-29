import { router } from '@inertiajs/react';
import DashboardCatalogSelect from '@/components/expenses/dashboard-catalog-select';
import DashboardPlaceFilters from '@/components/expenses/dashboard-place-filters';
import DateRangePicker from '@/components/humetria/date-range-picker';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { periodShortcuts } from '@/lib/date-range';
import { dashboardQuery } from '@/lib/expenses/dashboard';
import { index } from '@/routes/tenant/expenses';
import type { ExpenseDashboardFilters, ExpenseOption } from '@/types';

/** What narrows the dashboard: the days of the period, the center, the area, the person, the category and the project. */
export default function DashboardFilters({
    filters,
    categories,
    projects,
}: {
    filters: ExpenseDashboardFilters;
    categories: ExpenseOption[];
    projects: ExpenseOption[];
}) {
    const tenantSlug = useTenantSlug();
    const narrow = (next: Partial<ExpenseDashboardFilters>) =>
        router.get(
            index.url(tenantSlug),
            dashboardQuery({ ...filters, ...next }),
            { preserveState: true, preserveScroll: true, replace: true },
        );

    return (
        <div
            role="search"
            aria-label="Filtros de gastos"
            className="@container card p-5"
        >
            <div className="grid grid-cols-1 gap-4 @xl:grid-cols-2 @4xl:grid-cols-3">
                <DateRangePicker
                    id="expenses-period"
                    label="Periodo"
                    value={{ from: filters.from, to: filters.to }}
                    onChange={(period) => narrow(period)}
                    shortcuts={periodShortcuts()}
                    className="sm:w-full"
                />
                <DashboardPlaceFilters filters={filters} onChange={narrow} />
                <DashboardCatalogSelect
                    field={{
                        id: 'expenses-category',
                        label: 'Categoría',
                        all: 'Todas las categorías',
                        options: categories,
                    }}
                    value={filters.category}
                    onChange={(category) => narrow({ category })}
                />
                <DashboardCatalogSelect
                    field={{
                        id: 'expenses-project',
                        label: 'Proyecto',
                        all: 'Todos los proyectos',
                        options: projects,
                    }}
                    value={filters.project}
                    onChange={(project) => narrow({ project })}
                />
            </div>
        </div>
    );
}
