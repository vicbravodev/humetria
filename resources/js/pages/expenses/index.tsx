import { Head, Link, setLayoutProps } from '@inertiajs/react';
import { Download, Receipt } from 'lucide-react';
import DashboardFilters from '@/components/expenses/dashboard-filters';
import DashboardGroups from '@/components/expenses/dashboard-groups';
import DashboardLines from '@/components/expenses/dashboard-lines';
import DashboardOverdueNotice from '@/components/expenses/dashboard-overdue-notice';
import DashboardReview from '@/components/expenses/dashboard-review';
import DashboardShares from '@/components/expenses/dashboard-shares';
import DashboardSpend from '@/components/expenses/dashboard-spend';
import EmptyState from '@/components/humetria/empty-state';
import PageHeader from '@/components/humetria/page-header';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { dashboardQuery } from '@/lib/expenses/dashboard';
import { exportMethod } from '@/routes/tenant/expenses';
import { show as settings } from '@/routes/tenant/expenses/settings';
import type {
    ExpenseDashboardFilters,
    ExpenseDashboardGroup,
    ExpenseDashboardLine,
    ExpenseDashboardShares,
    ExpenseDashboardSummary,
    ExpenseDashboardTrends,
    ExpenseOption,
    Paginated,
} from '@/types';

/**
 * RH's dashboard of Gastos: four KPIs with their trends (approved, proven, advances given, overdue), where it was proven
 * the most by category, what asks for a look, the other groups, then every line, paged; narrowed by center, area, person, category and project. A company whose people
 * have asked for nothing yet sees what to set up first.
 */
export default function ExpensesIndex({
    hasRequests,
    filters,
    categories,
    projects,
    summary,
    groups,
    shares,
    trends,
    lines,
    canManage,
}: {
    hasRequests: boolean;
    canManage: boolean;
    filters: ExpenseDashboardFilters;
    categories: ExpenseOption[];
    projects: ExpenseOption[];
    summary: ExpenseDashboardSummary;
    groups: ExpenseDashboardGroup[];
    shares: ExpenseDashboardShares;
    trends: ExpenseDashboardTrends;
    lines: Paginated<ExpenseDashboardLine>;
}) {
    const tenantSlug = useTenantSlug();

    setLayoutProps({
        breadcrumbs: [{ title: 'Ordena tu operación' }, { title: 'Gastos' }],
    });

    return (
        <>
            <Head title="Gastos" />
            <div className="flex w-full flex-col gap-8 px-4 py-6 md:px-10 md:pt-8 md:pb-16">
                <PageHeader
                    title="Gastos"
                    description="Anticipos y reembolsos de tu gente: lo aprobado y lo comprobado en el periodo, y los anticipos como están hoy."
                >
                    {canManage && hasRequests && (
                        <Button
                            asChild
                            variant="outline"
                            className="max-sm:h-11 max-sm:w-full"
                        >
                            <a
                                href={exportMethod.url(tenantSlug, {
                                    query: dashboardQuery(filters),
                                })}
                                download
                            >
                                <Download aria-hidden />
                                Exportar CSV
                            </a>
                        </Button>
                    )}
                </PageHeader>
                {hasRequests ? (
                    <>
                        <DashboardFilters
                            filters={filters}
                            categories={categories}
                            projects={projects}
                        />
                        <DashboardSpend summary={summary} trends={trends} />
                        {summary.overdue.count > 0 && (
                            <DashboardOverdueNotice
                                count={summary.overdue.count}
                            />
                        )}
                        <DashboardShares shares={shares} />
                        <DashboardReview summary={summary} />
                        <DashboardGroups groups={groups} />
                        <DashboardLines lines={lines} />
                        <p className="text-meta text-muted-foreground">
                            El centro y el área son los de cada persona hoy: si
                            alguien cambió, sus gastos pasados van con ella.
                        </p>
                    </>
                ) : (
                    <EmptyState
                        icon={Receipt}
                        title="Aún no hay solicitudes"
                        action={
                            canManage ? (
                                <Button asChild>
                                    <Link href={settings.url(tenantSlug)}>
                                        Configurar Gastos
                                    </Link>
                                </Button>
                            ) : undefined
                        }
                    >
                        Aquí verás los anticipos y reembolsos que pida tu gente.
                        Primero elige los centros donde se usa y quién aprueba.
                    </EmptyState>
                )}
            </div>
        </>
    );
}
