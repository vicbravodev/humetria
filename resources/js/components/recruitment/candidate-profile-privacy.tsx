import CandidateProfileSection from '@/components/recruitment/candidate-profile-section';
import {
    aiPrivacyLine,
    consentLine,
    requestLine,
} from '@/lib/recruitment/candidate';
import type { ProfilePrivacy } from '@/types';

/** What the person consented to and under which notice, what the AI may do with their CV, and their open ARCO requests. */
export default function CandidateProfilePrivacy({
    privacy,
}: {
    privacy: ProfilePrivacy;
}) {
    return (
        <CandidateProfileSection id="consents" title="Consentimientos">
            <div className="flex flex-col gap-2 text-sm">
                {privacy.consents.map((consent) => (
                    <p key={consent.purpose}>{consentLine(consent)}</p>
                ))}
                <p>{aiPrivacyLine(privacy.ai)}</p>
            </div>
            {privacy.requests.length > 0 && (
                <div className="flex flex-col gap-1 border-t pt-3">
                    <h3 className="font-medium">Solicitudes ARCO abiertas</h3>
                    <ul className="flex flex-col gap-1 text-sm text-muted-foreground">
                        {privacy.requests.map((request) => (
                            <li key={request.id}>{requestLine(request)}</li>
                        ))}
                    </ul>
                </div>
            )}
        </CandidateProfileSection>
    );
}
