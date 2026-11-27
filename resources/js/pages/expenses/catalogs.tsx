import { Head, setLayoutProps } from '@inertiajs/react';
import CountTabs from '@/components/humetria/count-tabs';
import PageHeader from '@/components/humetria/page-header';
import CategoriesTable from '@/components/expenses/categories-table';
import ProjectsTable from '@/components/expenses/projects-table';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { expensesTrail } from '@/lib/expenses/trail';
import { show } from '@/routes/tenant/expenses/catalogs';
import type {
    ExpenseCatalogsTab,
    ExpenseCategoryRow,
    ExpenseProjectRow,
    Paginated,
} from '@/types';

/** The catalogs of Gastos: the categories of expense and the projects or clients a request may name. */
export default function ExpenseCatalogs({
    tab,
    counts,
    categories,
    projects,
}: {
    tab: ExpenseCatalogsTab;
    counts: { categories: number; projects: number };
    categories: Paginated<ExpenseCategoryRow>;
    projects: Paginated<ExpenseProjectRow>;
}) {
    const tenantSlug = useTenantSlug();
    const link = (next: ExpenseCatalogsTab) =>
        show.url(tenantSlug, { query: { tab: next } });

    setLayoutProps({ breadcrumbs: expensesTrail(tenantSlug, 'Catálogos') });

    return (
        <>
            <Head title="Catálogos de gastos" />
            <div className="flex w-full flex-col gap-6 px-4 py-6 md:px-10 md:pt-8 md:pb-16">
                <PageHeader
                    caption="Gastos"
                    title="Catálogos"
                    description="Las categorías con que tu gente clasifica cada gasto y los proyectos o clientes a los que lo carga."
                />
                <div>
                    <CountTabs
                        label="Secciones de los catálogos"
                        tabs={[
                            {
                                label: 'Categorías',
                                count: counts.categories,
                                href: link('categories'),
                                active: tab === 'categories',
                            },
                            {
                                label: 'Proyectos y clientes',
                                count: counts.projects,
                                href: link('projects'),
                                active: tab === 'projects',
                            },
                        ]}
                    />
                </div>
                {tab === 'categories' && (
                    <CategoriesTable categories={categories} />
                )}
                {tab === 'projects' && <ProjectsTable projects={projects} />}
            </div>
        </>
    );
}
