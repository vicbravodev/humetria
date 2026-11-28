import { CalendarDays, Mail, Phone, UserCheck } from 'lucide-react';
import { useState } from 'react';
import PageHeader from '@/components/humetria/page-header';
import RowMenu from '@/components/humetria/row-menu';
import CandidateProfileInternalDialog from '@/components/recruitment/candidate-profile-internal-dialog';
import CandidateProfileMove from '@/components/recruitment/candidate-profile-move';
import { Badge } from '@/components/ui/badge';
import { describeDate } from '@/lib/calendar-date';
import { dispositionTag } from '@/lib/recruitment/candidate';
import type { PageFact, ProfileCandidate, ProfileFocus } from '@/types';

function facts(
    candidate: ProfileCandidate,
    focus: ProfileFocus | null,
): PageFact[] {
    return [
        { icon: Mail, text: candidate.email },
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
 * Who the candidate is and where the application in focus stands: its stage, how to reach them, when and from where they
 * applied. «Mover a…» takes it to the next stage; the menu marks an employee of the company.
 */
export default function CandidateProfileHeader({
    candidate,
    focus,
}: {
    candidate: ProfileCandidate;
    focus: ProfileFocus | null;
}) {
    const [marking, setMarking] = useState(false);
    const tag = focus === null ? null : dispositionTag(focus.disposition);

    return (
        <>
            <PageHeader
                {...(focus === null
                    ? {}
                    : { caption: `Candidato · ${focus.vacancyTitle}` })}
                title={candidate.name}
                status={
                    focus !== null &&
                    tag !== null && (
                        <Badge variant={tag.variant}>
                            {focus.disposition === 'active'
                                ? `En ${focus.stage}`
                                : tag.label}
                        </Badge>
                    )
                }
                facts={facts(candidate, focus)}
            >
                {!candidate.internal && (
                    <RowMenu
                        label={`Más acciones de ${candidate.name}`}
                        items={[
                            {
                                label: 'Marcar como empleado interno',
                                icon: UserCheck,
                                onSelect: () => setMarking(true),
                            },
                        ]}
                    />
                )}
                <CandidateProfileMove focus={focus} />
            </PageHeader>
            <CandidateProfileInternalDialog
                candidateId={candidate.id}
                open={marking}
                onOpenChange={setMarking}
            />
        </>
    );
}
