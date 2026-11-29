import { Head, Link } from '@inertiajs/react';
import { BriefcaseBusiness, Lock } from 'lucide-react';
import EmptyState from '@/components/humetria/empty-state';
import Pagination from '@/components/humetria/pagination';
import PersonHeading from '@/components/humetria/person-heading';
import InternalVacancyCard from '@/components/recruitment/internal-vacancy-card';
import InternalVacancyPrivacy from '@/components/recruitment/internal-vacancy-privacy';
import WorkerFrame from '@/components/worker-frame';
import { mine as mineRoute } from '@/routes/portal/internal-jobs';
import { home } from '@/routes/worker';
import type { InternalVacancyRow, Paginated } from '@/types';

/**
 * «Vacantes internas» in the person's portal, in usted: the open vacancies for the company's people and their own
 * applications (only after a recent proof, «Ver mis postulaciones»), each with «Postularme» or how it stands. Their application is seen by RH and whoever interviews for it.
 */
export default function InternalVacancies({
    slug,
    company,
    vacancies,
    privacyNotice,
    mine,
}: {
    slug: string;
    company: string;
    vacancies: Paginated<InternalVacancyRow>;
    privacyNotice: string | null;
    /** Whether their applications show: only after a recent proof. */
    mine: boolean;
}) {
    return (
        <WorkerFrame company={company} back={home.url(slug)}>
            <Head title="Vacantes internas" />
            <PersonHeading title="Vacantes internas">
                Puestos abiertos para la gente de {company}. Se postula con un
                toque: ya sabemos quién es.
            </PersonHeading>
            {!mine && (
                <Link
                    href={mineRoute.url(slug)}
                    className="touch-hit flex w-fit items-center gap-1.5 font-medium text-primary"
                >
                    <Lock aria-hidden className="size-4" />
                    Ver mis postulaciones
                </Link>
            )}
            {vacancies.total === 0 ? (
                <EmptyState
                    icon={BriefcaseBusiness}
                    title="Hoy no hay vacantes internas"
                >
                    Cuando Recursos Humanos abra un puesto para la gente de la
                    empresa, aparecerá aquí.
                </EmptyState>
            ) : (
                <>
                    {vacancies.data.map((vacancy) => (
                        <InternalVacancyCard
                            key={vacancy.id}
                            slug={slug}
                            vacancy={vacancy}
                        />
                    ))}
                    <Pagination
                        page={vacancies}
                        label="Páginas de vacantes internas"
                        pinned={false}
                        portal
                    />
                    <p className="text-muted-foreground">
                        Su postulación la ve Recursos Humanos y quien entrevista
                        para ese puesto.
                    </p>
                    <InternalVacancyPrivacy notice={privacyNotice} />
                </>
            )}
        </WorkerFrame>
    );
}
