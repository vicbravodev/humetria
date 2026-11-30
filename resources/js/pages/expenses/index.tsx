import { Head, Link, setLayoutProps } from '@inertiajs/react';
import { Receipt } from 'lucide-react';
import DashboardExports from '@/components/expenses/dashboard-exports';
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
import { summaryDescription } from '@/lib/expenses/dashboard';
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
import { NAV_GROUPS } from '@/lib/nav-groups';

/**
 * RH's dashboard of Gastos: four KPIs with their trends (approved, proven, advances given, overdue), where it was proven
 * the most by category, what asks for a look, the other groups, then every line, paged; narrowed by center, area, person, category and project.
 * Whoever manages Gastos downloads its lines, and its invoices with their taxes for accounting, with the same filters. A company whose people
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
        breadcrumbs: [{ title: NAV_GROUPS.pay }, { title: 'Gastos' }],
    });

    return (
        <>
            <Head title="Gastos" />
            <div className="flex w-full flex-col gap-8 px-4 py-6 md:px-10 md:py-8">
                <PageHeader
                    caption="Gastos"
                    title="Resumen"
                    description={summaryDescription(hasRequests, filters)}
                >
                    {canManage && hasRequests && (
                        <DashboardExports filters={filters} />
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
