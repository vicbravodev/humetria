import { Head, setLayoutProps } from '@inertiajs/react';
import { ChartColumn, Download } from 'lucide-react';
import ClearFiltersAction from '@/components/humetria/clear-filters-action';
import EmptyState from '@/components/humetria/empty-state';
import PageHeader from '@/components/humetria/page-header';
import MetricsFilters from '@/components/recruitment/metrics-filters';
import MetricsReport from '@/components/recruitment/metrics-report';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { recruitmentTrail } from '@/lib/recruitment/trail';
import { evidence } from '@/routes/tenant/recruitment';
import type { RecruitmentMetricsProps } from '@/types';

/**
 * Métricas de reclutamiento (board Métricas): three KPI, the conversion by stage, where the hires came from and the time to
 * fill by month, each with how it is calculated (ISO/TS 30430). Counts of processes: no minimum per group.
 */
export default function RecruitmentMetrics(props: RecruitmentMetricsProps) {
    setLayoutProps({ breadcrumbs: recruitmentTrail('Métricas') });
    const tenantSlug = useTenantSlug();

    return (
        <>
            <Head title="Métricas de reclutamiento" />
            <div className="flex w-full flex-col gap-8 px-4 py-6 md:px-10 md:py-8">
                <PageHeader
                    title="Métricas de reclutamiento"
                    description={props.summary}
                >
                    {props.canExportEvidence && (
                        // A download, not a visit: the ZIP of the period chosen, evidence for the company to review.
                        <Button variant="outline" asChild>
                            <a
                                href={evidence.url(tenantSlug, {
                                    query: { period: props.filters.period },
                                })}
                                download
                            >
                                <Download aria-hidden />
                                Descargar evidencia NMX-R-025
                            </a>
                        </Button>
                    )}
                </PageHeader>
                <MetricsFilters
                    filters={props.filters}
                    periods={props.periods}
                />
                {props.empty ? (
                    <EmptyState
                        icon={ChartColumn}
                        title="Sin movimiento en el periodo"
                        action={
                            <ClearFiltersAction
                                keys={['center', 'area', 'period']}
                                label="Quitar filtros"
                            />
                        }
                    >
                        Nadie se postuló, avanzó ni recibió una oferta con estos
                        filtros. Prueba otro periodo, o todos los centros y
                        áreas.
                    </EmptyState>
                ) : (
                    <MetricsReport {...props} />
                )}
                <p className="max-w-155 text-sm text-muted-foreground">
                    Son conteos de procesos de selección, no respuestas de
                    personas: no aplica el mínimo por grupo. El costo por
                    contratación llegará cuando se capturen los costos.
                </p>
            </div>
        </>
    );
}
