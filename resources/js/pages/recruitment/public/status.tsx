import { Head } from '@inertiajs/react';
import CandidateApplicationCard from '@/components/recruitment/candidate-application-card';
import CandidatePrivacyActions from '@/components/recruitment/candidate-privacy-actions';
import CandidateTalentPool from '@/components/recruitment/candidate-talent-pool';
import CareersShell from '@/components/recruitment/careers-shell';
import type { CandidateStatusProps } from '@/types';

/** The candidate follows their applications from their personal link (board estado-candidato). */
export default function CandidateStatus({
    company,
    applications,
    talentPool,
    ...privacy
}: CandidateStatusProps) {
    const title =
        applications.length === 1 ? 'Su postulación' : 'Sus postulaciones';

    return (
        <CareersShell company={company}>
            <Head title={title} />
            <div className="mx-auto flex w-full max-w-[720px] flex-col gap-8 px-4 py-6 md:px-6 md:py-10">
                <div className="flex flex-col gap-1.5">
                    <h1 className="text-[2rem] leading-10 font-semibold tracking-[-0.01em]">
                        {title}
                    </h1>
                    <p className="text-muted-foreground">{company}</p>
                </div>
                {applications.map((application) => (
                    <CandidateApplicationCard
                        key={application.id}
                        application={application}
                    />
                ))}
                {talentPool !== null && (
                    <CandidateTalentPool talentPool={talentPool} />
                )}
                <CandidatePrivacyActions {...privacy} />
                <p className="text-base text-muted-foreground">
                    Este enlace es solo para usted. Si lo pierde o se vence,
                    pida otro con su correo.
                </p>
            </div>
        </CareersShell>
    );
}
