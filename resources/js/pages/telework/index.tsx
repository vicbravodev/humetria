import { Head, Link, setLayoutProps } from '@inertiajs/react';
import { Building2 } from 'lucide-react';
import EmptyState from '@/components/humetria/empty-state';
import PageHeader from '@/components/humetria/page-header';
import StackedTable from '@/components/humetria/stacked-table';
import Pagination from '@/components/humetria/pagination';
import CenterRouteRow from '@/components/telework/center-route-row';
import CentersCompany from '@/components/telework/centers-company';
import { Button } from '@/components/ui/button';
import {
    TableBody,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { centersIntro } from '@/lib/telework/centers';
import { dashboard } from '@/routes/tenant';
import { index as workCenters, onboarding } from '@/routes/tenant/work-centers';
import type {
    CenterCard as Card,
    Paginated,
    TeleworkCompany,
    TeleworkSummary,
} from '@/types';

/** Board V2-Centros-N037: NOM-037 in every center, what is done once for the company, and the route of each center. */
export default function TeleworkIndex({
    centers,
    summary,
    company,
    canManage,
}: {
    centers: Paginated<Card>;
    summary: TeleworkSummary;
    company: TeleworkCompany;
    canManage: boolean;
}) {
    const tenantSlug = useTenantSlug();
    setLayoutProps({
        breadcrumbs: [
            { title: 'Panel', href: dashboard(tenantSlug) },
            { title: 'NOM-037' },
        ],
    });

    return (
        <>
            <Head title="NOM-037" />
            <div className="flex w-full flex-col gap-8 px-4 py-6 md:px-10 md:py-8">
                <PageHeader
                    title="Teletrabajo en tus centros"
                    description={centersIntro(summary)}
                >
                    {canManage && (
                        <Button asChild variant="outline">
                            <Link href={onboarding(tenantSlug)}>
                                Revisar otro centro
                            </Link>
                        </Button>
                    )}
                </PageHeader>
                {centers.total > 0 && (
                    <CentersCompany company={company} canManage={canManage} />
                )}
                <section aria-labelledby="each" className="flex flex-col gap-3">
                    <div>
                        <h2 id="each" className="text-xl font-semibold">
                            En cada centro
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            Personas, lugares, Comisión y avisos son de cada
                            centro.
                        </p>
                    </div>
                    {centers.total === 0 ? (
                        <EmptyState
                            icon={Building2}
                            title="Sin centros de trabajo"
                            {...(canManage
                                ? {
                                      action: (
                                          <Button asChild>
                                              <Link
                                                  href={workCenters.url(
                                                      tenantSlug,
                                                  )}
                                              >
                                                  Ir a centros de trabajo
                                              </Link>
                                          </Button>
                                      ),
                                  }
                                : {})}
                        >
                            NOM-037 se lleva por centro de trabajo. Da de alta
                            el primero para empezar.
                        </EmptyState>
                    ) : (
                        <StackedTable>
                            <TableHeader>
                                <TableRow>
                                    <TableHead>Centro</TableHead>
                                    <TableHead>Personas</TableHead>
                                    <TableHead>Dónde va</TableHead>
                                    <TableHead>Lo siguiente</TableHead>
                                    <TableHead>
                                        <span className="sr-only">
                                            Acciones
                                        </span>
                                    </TableHead>
                                </TableRow>
                            </TableHeader>
                            <TableBody>
                                {centers.data.map((card) => (
                                    <CenterRouteRow key={card.id} card={card} />
                                ))}
                            </TableBody>
                        </StackedTable>
                    )}
                    <Pagination
                        page={centers}
                        label="Páginas de centros de trabajo"
                        pinned={false}
                    />
                </section>
            </div>
        </>
    );
}
