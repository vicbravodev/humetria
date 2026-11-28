import { CircleX, UserCheck } from 'lucide-react';
import { useState } from 'react';
import RowMenu from '@/components/humetria/row-menu';
import type { RowMenuItem } from '@/components/humetria/row-menu';
import CandidateProfileInternalDialog from '@/components/recruitment/candidate-profile-internal-dialog';
import PipelineRejectDialog from '@/components/recruitment/pipeline-reject-dialog';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import type { Option } from '@/lib/option-search';
import type { ProfileCandidate, ProfileFocus } from '@/types';

/**
 * «Más acciones» of the candidate: mark an employee of the company, and reject the application in focus with a reason of
 * the catalog, as the board does.
 */
export default function CandidateProfileActions({
    candidate,
    focus,
    reasons,
}: {
    candidate: ProfileCandidate;
    focus: ProfileFocus | null;
    reasons: Option[];
}) {
    const tenantSlug = useTenantSlug();
    const [marking, setMarking] = useState(false);
    const [rejecting, setRejecting] = useState(false);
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
