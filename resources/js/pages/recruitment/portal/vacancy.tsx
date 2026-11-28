import { Head } from '@inertiajs/react';
import PersonHeading from '@/components/humetria/person-heading';
import HiringCandidates from '@/components/recruitment/hiring-candidates';
import WorkerFrame from '@/components/worker-access/worker-frame';
import { show } from '@/routes/portal/hiring';
import type { HiringCandidateRow, Paginated, VacancyStatus } from '@/types';

/** One vacancy of the boss, in usted: its candidates still in the process, to open each one and give their scorecard. */
export default function HiringPortalVacancy({
    slug,
    company,
    vacancy,
    filters,
    candidates,
}: {
    slug: string;
    company: string;
    vacancy: { id: string; title: string; status: VacancyStatus };
    filters: { q: string };
    candidates: Paginated<HiringCandidateRow>;
}) {
    return (
        <WorkerFrame company={company} back={show.url(slug)}>
            <Head title={vacancy.title} />
            <PersonHeading title={vacancy.title}>
                Los candidatos que siguen en el proceso. Ver una ficha queda
                registrado.
            </PersonHeading>
            <HiringCandidates
                slug={slug}
                vacancyId={vacancy.id}
                filters={filters}
                candidates={candidates}
            />
        </WorkerFrame>
    );
}
