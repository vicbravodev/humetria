import { Head, setLayoutProps } from '@inertiajs/react';
import CandidateProfileAi from '@/components/recruitment/candidate-profile-ai';
import CandidateProfileAnswers from '@/components/recruitment/candidate-profile-answers';
import CandidateProfileApplications from '@/components/recruitment/candidate-profile-applications';
import CandidateProfileCv from '@/components/recruitment/candidate-profile-cv';
import CandidateProfileHeader from '@/components/recruitment/candidate-profile-header';
import CandidateProfileHistory from '@/components/recruitment/candidate-profile-history';
import CandidateProfileOffer from '@/components/recruitment/candidate-profile-offer';
import CandidateProfilePrivacy from '@/components/recruitment/candidate-profile-privacy';
import CandidateProfileScorecards from '@/components/recruitment/candidate-profile-scorecards';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import type { Option } from '@/lib/option-search';
import { recruitmentTrail } from '@/lib/recruitment/trail';
import { index, show } from '@/routes/tenant/recruitment/vacancies';
import type {
    ProfileAi,
    ProfileAiAssess,
    ProfileAnswer,
    ProfileApplication,
    ProfileCandidate,
    ProfileCv,
    ProfileEvaluation,
    ProfileFocus,
    ProfileInterview,
    ProfileMoment,
    ProfileOfferSection,
    ProfilePrivacy,
    ProfileScheduling,
    ProfileScorecard,
} from '@/types';

type CandidatePageProps = ProfileOfferSection & {
    candidate: ProfileCandidate;
    focus: ProfileFocus | null;
    applications: ProfileApplication[];
    history: ProfileMoment[];
    answers: ProfileAnswer[];
    cvs: ProfileCv[];
    ai: ProfileAi | null;
    scorecards: ProfileScorecard[];
    interviews: ProfileInterview[];
    scheduling: ProfileScheduling | null;
    evaluation: ProfileEvaluation | null;
    privacy: ProfilePrivacy;
    reasons: Option[];
    aiAssess: ProfileAiAssess | null;
    onboardingUrl: string | null;
};

/**
 * The page of one candidate (only for whoever reviews candidates, never recorded): what the AI read, the scorecards and
 * the history of the application in focus; at the side the CV, the answers, every application and the consents. Never a
 * photo, the age, the sex nor the marital status.
 */
export default function RecruitmentCandidate({
    candidate,
    focus,
    applications,
    history,
    answers,
    cvs,
    ai,
    scorecards,
    interviews,
    scheduling,
    evaluation,
    privacy,
    reasons,
    aiAssess,
    onboardingUrl,
    ...offerSection
}: CandidatePageProps) {
    const tenantSlug = useTenantSlug();

    setLayoutProps({
        breadcrumbs: recruitmentTrail(
            { title: 'Vacantes', href: index.url(tenantSlug) },
            ...(focus === null
                ? []
                : [
                      {
                          title: focus.vacancyTitle,
                          href: show.url({
                              tenant: tenantSlug,
                              vacancy: focus.vacancyId,
                          }),
                      },
                  ]),
            candidate.name,
        ),
    });

    return (
        <>
            <Head title={candidate.name} />
            <div className="flex w-full min-w-0 flex-col gap-6 px-4 pt-6 pb-24 md:gap-8 md:px-10 md:pt-8 md:pb-16">
                <CandidateProfileHeader
                    candidate={candidate}
                    focus={focus}
                    reasons={reasons}
                    interviews={{ list: interviews, scheduling }}
                    offers={{ section: offerSection, onboardingUrl }}
                />
                <div className="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_360px]">
                    <div className="flex min-w-0 flex-col gap-6">
                        <CandidateProfileAi
                            ai={ai}
                            privacy={privacy.ai}
                            assess={aiAssess}
                            applicationId={focus?.id ?? null}
                        />
                        <CandidateProfileScorecards
                            scorecards={scorecards}
                            interviews={interviews}
                            evaluation={evaluation}
                        />
                        <CandidateProfileOffer
                            applicationId={focus?.id ?? null}
                            name={candidate.name}
                            section={offerSection}
                        />
                        <CandidateProfileHistory history={history} />
                        {ai === null &&
                            aiAssess === 'off' &&
                            focus?.disposition === 'active' && (
                                <p className="text-sm text-muted-foreground">
                                    La IA está apagada para esta vacante o para
                                    la empresa.
                                </p>
                            )}
                    </div>
                    <aside className="flex min-w-0 flex-col gap-6">
                        <CandidateProfileCv
                            candidateId={candidate.id}
                            cvs={cvs}
                        />
                        <CandidateProfileAnswers
                            candidateId={candidate.id}
                            answers={answers}
                        />
                        <CandidateProfileApplications
                            candidateId={candidate.id}
                            applications={applications}
                            offer={offerSection.offer}
                        />
                        <CandidateProfilePrivacy privacy={privacy} />
                    </aside>
                </div>
            </div>
        </>
    );
}
