import CandidateProfileSection from '@/components/recruitment/candidate-profile-section';
import { offerLine } from '@/lib/recruitment/candidate';
import type { ProfileOffer } from '@/types';

/** The latest version of the offer of the application in focus. Task 20 drafts, approves and sends it. */
export default function CandidateProfileOffer({
    offer,
}: {
    offer: ProfileOffer | null;
}) {
    if (offer === null) {
        return null;
    }

    return (
        <CandidateProfileSection id="offer" title="Oferta">
            <p className="text-sm">{offerLine(offer)}</p>
        </CandidateProfileSection>
    );
}
