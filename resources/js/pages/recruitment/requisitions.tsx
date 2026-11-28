import { Head, Link, setLayoutProps } from '@inertiajs/react';
import PageHeader from '@/components/humetria/page-header';
import Pagination from '@/components/humetria/pagination';
import RequisitionsEmpty from '@/components/recruitment/requisitions-empty';
import RequisitionsTable from '@/components/recruitment/requisitions-table';
import RequisitionsToolbar from '@/components/recruitment/requisitions-toolbar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { recruitmentTrail } from '@/lib/recruitment/trail';
import { create } from '@/routes/tenant/recruitment/vacancies';
import type { Paginated, RequisitionRow as Row, RequisitionTab } from '@/types';

/**
 * The requisitions the managers ask for from their portal, by tab, the waiting ones from the oldest; whoever may approve
 * answers each in its row. Approving one makes its vacancy with the level, openings and range fixed. Paged on the server.
 */
export default function RecruitmentRequisitions({
    tab,
    counts,
    filters,
    remindAfterDays,
    requisitions,
    canDecide,
    canManage,
}: {
    tab: RequisitionTab;
    counts: Record<RequisitionTab, number>;
    filters: { q: string };
    remindAfterDays: number;
    requisitions: Paginated<Row>;
    canDecide: boolean;
    canManage: boolean;
}) {
    const tenantSlug = useTenantSlug();

    setLayoutProps({ breadcrumbs: recruitmentTrail('Requisiciones') });

    return (
        <>
            <Head title="Requisiciones" />
            <div className="flex w-full flex-col gap-6 px-4 py-6 md:gap-8 md:px-10 md:pt-8 md:pb-16">
                <PageHeader
                    title="Requisiciones"
                    status={
                        counts.pending > 0 ? (
                            <Badge variant="warning">
                                {counts.pending} por aprobar
                            </Badge>
                        ) : undefined
                    }
                    description="Las plazas que piden los jefes desde su portal. Al aprobar una se crea su vacante con nivel, plazas y rango fijos."
                >
                    {canManage && (
                        <Button
                            asChild
                            variant="outline"
                            className="max-sm:h-11 max-sm:w-full"
                        >
                            <Link href={create(tenantSlug)}>
                                Crear vacante sin requisición
                            </Link>
                        </Button>
                    )}
                </PageHeader>
                <RequisitionsToolbar
                    filters={{ ...filters, tab }}
                    counts={counts}
                />
                {requisitions.data.length === 0 ? (
                    <RequisitionsEmpty tab={tab} searching={filters.q !== ''} />
                ) : (
                    <>
                        {tab === 'pending' && (
                            <p className="text-sm text-muted-foreground">
                                De la más antigua a la más reciente. A los{' '}
                                {remindAfterDays} días sin respuesta le avisamos
                                a quien aprueba.
                            </p>
                        )}
                        <RequisitionsTable
                            tab={tab}
                            requisitions={requisitions.data}
                            remindAfterDays={remindAfterDays}
                            canDecide={canDecide}
                            canManage={canManage}
                        />
                    </>
                )}
                <Pagination
                    page={requisitions}
                    label="Páginas de requisiciones"
                />
            </div>
        </>
    );
}
