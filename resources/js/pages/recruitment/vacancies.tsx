import { Head, Link, setLayoutProps } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import PageHeader from '@/components/humetria/page-header';
import Pagination from '@/components/humetria/pagination';
import VacanciesEmpty from '@/components/recruitment/vacancies-empty';
import VacanciesToolbar from '@/components/recruitment/vacancies-toolbar';
import VacancyRow from '@/components/recruitment/vacancy-row';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { vacanciesSummary } from '@/lib/recruitment/vacancies';
import { recruitmentTrail } from '@/lib/recruitment/trail';
import { index as requisitions } from '@/routes/tenant/recruitment/requisitions';
import { create } from '@/routes/tenant/recruitment/vacancies';
import type {
    Paginated,
    VacancyListFilters,
    VacancyRow as Row,
    VacancyTab,
} from '@/types';

/**
 * The vacancies of the company by tab, each a row with its openings, its active applications by stage and what it waits
 * for; searched and paged on the server.
 */
export default function RecruitmentVacancies({
    tab,
    counts,
    summary,
    filters,
    vacancies,
    canManage,
}: {
    tab: VacancyTab;
    counts: Record<VacancyTab, number>;
    summary: { openVacancies: number; seatsToFill: number };
    filters: VacancyListFilters;
    vacancies: Paginated<Row>;
    canManage: boolean;
}) {
    const tenantSlug = useTenantSlug();

    setLayoutProps({ breadcrumbs: recruitmentTrail('Vacantes') });

    return (
        <>
            <Head title="Vacantes" />
            <div className="flex w-full flex-col gap-6 px-4 py-6 md:gap-8 md:px-10 md:pt-8 md:pb-16">
                <PageHeader
                    title="Vacantes"
                    description={vacanciesSummary(
                        summary.openVacancies,
                        summary.seatsToFill,
                    )}
                >
                    <Button
                        asChild
                        variant="outline"
                        className="max-sm:h-11 max-sm:w-full"
                    >
                        <Link href={requisitions(tenantSlug)}>
                            Ver requisiciones
                        </Link>
                    </Button>
                    {canManage && (
                        <Button asChild className="max-sm:h-11 max-sm:w-full">
                            <Link href={create(tenantSlug)}>
                                <Plus aria-hidden />
                                Crear vacante
                            </Link>
                        </Button>
                    )}
                </PageHeader>
                <VacanciesToolbar
                    filters={{ ...filters, tab }}
                    counts={counts}
                />
                {vacancies.data.length === 0 ? (
                    <VacanciesEmpty
                        tab={tab}
                        filters={filters}
                        canManage={canManage}
                    />
                ) : (
                    <>
                        <ul
                            aria-label="Vacantes"
                            className="list-none rounded-[14px] border bg-card"
                        >
                            {vacancies.data.map((vacancy) => (
                                <VacancyRow
                                    key={vacancy.id}
                                    vacancy={vacancy}
                                    canManage={canManage}
                                />
                            ))}
                        </ul>
                        <p className="text-sm text-muted-foreground">
                            Cada número son las postulaciones activas en esa
                            etapa. Las rechazadas y retiradas se ven dentro de
                            cada vacante.
                        </p>
                    </>
                )}
                <Pagination page={vacancies} label="Páginas de vacantes" />
            </div>
        </>
    );
}
