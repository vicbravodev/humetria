import { Head } from '@inertiajs/react';
import PersonHeading from '@/components/humetria/person-heading';
import HiringNextInterview from '@/components/recruitment/hiring-next-interview';
import HiringRequisitions from '@/components/recruitment/hiring-requisitions';
import HiringVacancies from '@/components/recruitment/hiring-vacancies';
import WorkerFrame from '@/components/worker-access/worker-frame';
import { home } from '@/routes/worker';
import type {
    HiringNextInterview as NextInterview,
    HiringRequisitionRow,
    HiringVacancyRow,
    Paginated,
} from '@/types';

/**
 * «Contratación» in the portal of a boss RH marked as hiring manager, in usted: their next interview, their vacancies and
 * the openings they asked for, with «Pedir una plaza». Counts only: who a candidate is shows behind a recent proof.
 */
export default function HiringPortal({
    slug,
    company,
    nextInterview,
    vacancies,
    requisitions,
}: {
    slug: string;
    company: string;
    nextInterview: NextInterview | null;
    vacancies: Paginated<HiringVacancyRow>;
    requisitions: Paginated<HiringRequisitionRow>;
}) {
    return (
        <WorkerFrame company={company} back={home.url(slug)}>
            <Head title="Contratación" />
            <PersonHeading title="Contratación">
                Las plazas que pidió y las vacantes de su equipo.
            </PersonHeading>
            <HiringNextInterview slug={slug} interview={nextInterview} />
            <HiringVacancies slug={slug} vacancies={vacancies} />
            <HiringRequisitions slug={slug} requisitions={requisitions} />
            <p className="text-muted-foreground">
                Mover candidatos de etapa, rechazar y hacer ofertas lo hace
                Recursos Humanos. Su voz es su evaluación.
            </p>
        </WorkerFrame>
    );
}
