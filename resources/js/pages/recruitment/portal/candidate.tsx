import { Head } from '@inertiajs/react';
import { FileText, ShieldCheck } from 'lucide-react';
import Initials from '@/components/humetria/initials';
import HiringCandidateAi from '@/components/recruitment/hiring-candidate-ai';
import HiringCandidateAnswers from '@/components/recruitment/hiring-candidate-answers';
import HiringCandidateEmpty from '@/components/recruitment/hiring-candidate-empty';
import HiringEvaluation from '@/components/recruitment/hiring-evaluation';
import HiringScorecards from '@/components/recruitment/hiring-scorecards';
import { Button } from '@/components/ui/button';
import WorkerFrame from '@/components/worker-access/worker-frame';
import { EVALUATION_FORM } from '@/lib/recruitment/hiring';
import { cv } from '@/routes/portal/hiring/applications';
import { show } from '@/routes/portal/hiring/vacancies';
import type { HiringCandidate } from '@/types';

/**
 * A candidate of a vacancy of the boss, behind a recent proof, in usted: who and where in the process, their CV, their
 * answers, the reading of the AI when RH asked for one, and their scorecard. No button to move, reject or offer.
 */
export default function HiringPortalCandidate({
    slug,
    company,
    candidate,
}: {
    slug: string;
    company: string;
    candidate: HiringCandidate;
}) {
    const evaluation = candidate.evaluation;
    const subtitle = [
        candidate.vacancyTitle,
        candidate.interview === null
            ? candidate.stage
            : `Entrevista ${candidate.interview.when}`,
    ].join(' · ');

    return (
        <WorkerFrame
            company={company}
            back={show.url({ tenant: slug, vacancy: candidate.vacancyId })}
            actions={
                evaluation !== null && (
                    <Button
                        type="submit"
                        form={EVALUATION_FORM}
                        className="h-14 w-full text-lg font-semibold"
                    >
                        Enviar mi evaluación
                    </Button>
                )
            }
        >
            {/* Not the name: the tab and the history of a shared phone would keep it. */}
            <Head title="Candidato" />
            <p className="flex items-center gap-1.5 text-sm text-muted-foreground">
                <ShieldCheck aria-hidden className="size-4 shrink-0" />
                Ver esta ficha queda registrado.
            </p>
            <div className="flex items-center gap-3">
                <Initials name={candidate.name} className="size-12 text-base" />
                <div className="flex min-w-0 flex-col">
                    <h1 className="text-[26px] leading-[34px] font-semibold tracking-[-0.01em]">
                        {candidate.name}
                    </h1>
                    <p className="text-muted-foreground">{subtitle}</p>
                </div>
            </div>
            {candidate.cv !== null && (
                <Button
                    asChild
                    variant="outline"
                    className="h-12 w-full text-base"
                >
                    <a
                        href={cv.url({
                            tenant: slug,
                            application: candidate.applicationId,
                        })}
                        download
                    >
                        <FileText aria-hidden />
                        Ver su CV
                    </a>
                </Button>
            )}
            <HiringCandidateAi ai={candidate.ai} />
            <HiringCandidateAnswers answers={candidate.answers} />
            {evaluation !== null && (
                <HiringEvaluation slug={slug} evaluation={evaluation} />
            )}
            <HiringScorecards scorecards={candidate.scorecards} />
            <HiringCandidateEmpty candidate={candidate} />
        </WorkerFrame>
    );
}
