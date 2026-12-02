import { CalendarClock, CircleX, UserCheck } from 'lucide-react';
import { useState } from 'react';
import RowMenu from '@/components/humetria/row-menu';
import type { RowMenuItem } from '@/components/humetria/row-menu';
import CandidateInterviewSheet from '@/components/recruitment/candidate-interview-sheet';
import CandidateProfileInternalDialog from '@/components/recruitment/candidate-profile-internal-dialog';
import PipelineRejectDialog from '@/components/recruitment/pipeline-reject-dialog';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import type { Option } from '@/lib/option-search';
import { nextInterview } from '@/lib/recruitment/interviews';
import type {
    ProfileCandidate,
    ProfileFocus,
    ProfileInterview,
    ProfileScheduling,
} from '@/types';

// Moving an interview asks neither its stage nor who interviews: those stay as they were.
const SCHEDULED: ProfileScheduling = { stageId: null, stages: [], team: [] };

/**
 * «Más acciones» of the candidate: mark an employee of the company, change the date of the next interview of the
 * application in focus, and reject it with a reason of the catalog, as the board does.
 */
export default function CandidateProfileActions({
    candidate,
    focus,
    reasons,
    interviews,
}: {
    candidate: ProfileCandidate;
    focus: ProfileFocus | null;
    reasons: Option[];
    interviews: {
        list: ProfileInterview[];
        scheduling: ProfileScheduling | null;
    };
}) {
    const tenantSlug = useTenantSlug();
    const [marking, setMarking] = useState(false);
    const [rejecting, setRejecting] = useState(false);
    // The interview being moved: once it is cancelled or moved past, the panel closes with it.
    const [moving, setMoving] = useState<string | null>(null);
    const next = nextInterview(interviews.list, interviews.scheduling);
    const items: RowMenuItem[] = [
        ...(candidate.internal
            ? []
            : [
                  {
                      label: 'Marcar como empleado interno',
                      icon: UserCheck,
                      onSelect: () => setMarking(true),
                  },
              ]),
        ...(next === null
            ? []
            : [
                  {
                      label: 'Cambiar fecha de la entrevista',
                      icon: CalendarClock,
                      onSelect: () => setMoving(next.id),
                  },
              ]),
        ...(focus?.disposition === 'active'
            ? [
                  {
                      label: 'Rechazar con motivo',
                      icon: CircleX,
                      onSelect: () => setRejecting(true),
                      destructive: true,
                  },
              ]
            : []),
    ];

    if (items.length === 0) {
        return null;
    }

    return (
        <>
            <RowMenu
                label={`Más acciones de ${candidate.name}`}
                items={items}
            />
            <CandidateProfileInternalDialog
                candidateId={candidate.id}
                open={marking}
                onOpenChange={setMarking}
            />
            {focus !== null && next !== null && (
                <CandidateInterviewSheet
                    applicationId={focus.id}
                    scheduling={SCHEDULED}
                    interview={next}
                    open={moving === next.id}
                    onOpenChange={(open) => setMoving(open ? next.id : null)}
                />
            )}
            {focus !== null && (
                <PipelineRejectDialog
                    route={{ tenant: tenantSlug, vacancy: focus.vacancyId }}
                    ids={rejecting ? [focus.id] : []}
                    reasons={reasons}
                    onClose={() => setRejecting(false)}
                />
            )}
        </>
    );
}
