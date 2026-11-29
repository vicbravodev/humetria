import { CalendarDays, Mail, Phone, UserCheck } from 'lucide-react';
import PageHeader from '@/components/humetria/page-header';
import CandidateProfileActions from '@/components/recruitment/candidate-profile-actions';
import CandidateProfileDuplicate from '@/components/recruitment/candidate-profile-duplicate';
import CandidateProfileLead from '@/components/recruitment/candidate-profile-lead';
import CandidateProfileMove from '@/components/recruitment/candidate-profile-move';
import CandidateProfileSchedule from '@/components/recruitment/candidate-profile-schedule';
import { Badge } from '@/components/ui/badge';
import { describeDate } from '@/lib/calendar-date';
import type { Option } from '@/lib/option-search';
import { dispositionTag, profileLead } from '@/lib/recruitment/candidate';
import type {
    PageFact,
    ProfileCandidate,
    ProfileFocus,
    ProfileInterview,
    ProfileOfferSection,
    ProfileScheduling,
} from '@/types';

function facts(
    candidate: ProfileCandidate,
    focus: ProfileFocus | null,
): PageFact[] {
    return [
        ...(candidate.email === null
            ? []
            : [{ icon: Mail, text: candidate.email }]),
        ...(candidate.mobile === null
            ? []
            : [{ icon: Phone, text: candidate.mobile }]),
        ...(focus === null
            ? []
            : [
                  {
                      icon: CalendarDays,
                      text: `Se postuló el ${describeDate(focus.appliedOn) ?? focus.appliedOn} · ${focus.source}`,
                  },
              ]),
        ...(candidate.internal
            ? [{ icon: UserCheck, text: 'Empleado interno' }]
            : []),
    ];
}

/**
 * The badge of the header: where the application in focus stands; once the candidate accepted, that they did, as the
 * card on the board says.
 */
function stageBadge(focus: ProfileFocus | null, section: ProfileOfferSection) {
    if (focus === null) {
        return null;
    }

    const tag = dispositionTag(focus.disposition);
    const active = focus.disposition === 'active';

    if (active && section.offer?.status === 'accepted') {
        return <Badge variant="success">Aceptó la oferta</Badge>;
    }

    return (
        <Badge variant={tag.variant}>
            {active ? `En ${focus.stage}` : tag.label}
        </Badge>
    );
}

/**
 * Who the candidate is and where the application in focus stands: its stage, how to reach them, when and from where they
 * applied. «Agendar entrevista» sets one with its invitation, «Mover a…» takes it to the next stage; once there is an offer
 * the stage decides the primary action instead («Contratar», «Ver oferta», «Ver expediente de ingreso»); the menu marks an
 * employee of the company, changes the date of the next interview or rejects with a reason.
 */
export default function CandidateProfileHeader({
    candidate,
    focus,
    reasons,
    interviews,
    offers,
}: {
    candidate: ProfileCandidate;
    focus: ProfileFocus | null;
    reasons: Option[];
    interviews: {
        list: ProfileInterview[];
        scheduling: ProfileScheduling | null;
    };
    /** The offer of the application in focus and the file of a hire: what decides the primary action. */
    offers: { section: ProfileOfferSection; onboardingUrl: string | null };
}) {
    const { section, onboardingUrl } = offers;
    const lead = profileLead({
        offer: section.offer,
        hire: section.canOffer && section.hire !== null,
        onboardingUrl,
        seesOffers: section.canOffer,
    });

    return (
        <>
            <PageHeader
                {...(focus === null
                    ? {}
                    : { caption: `Candidato · ${focus.vacancyTitle}` })}
                title={candidate.name}
                status={stageBadge(focus, section)}
                facts={facts(candidate, focus)}
            >
                <CandidateProfileActions
                    candidate={candidate}
                    focus={focus}
                    reasons={reasons}
                    interviews={interviews}
                />
                {lead === null || focus === null ? (
                    <>
                        <CandidateProfileSchedule
                            focus={focus}
                            scheduling={interviews.scheduling}
                        />
                        <CandidateProfileMove focus={focus} />
                    </>
                ) : (
                    <CandidateProfileLead
                        lead={lead}
                        focus={focus}
                        name={candidate.name}
                        section={section}
                        onboardingUrl={onboardingUrl}
                    />
                )}
            </PageHeader>
            <CandidateProfileDuplicate candidateId={candidate.id} />
        </>
    );
}
