import { Link } from '@inertiajs/react';
import { useState } from 'react';
import CandidateProfileHire from '@/components/recruitment/candidate-profile-hire';
import CandidateProfileSection from '@/components/recruitment/candidate-profile-section';
import OfferTermsSheet from '@/components/recruitment/offer-terms-sheet';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { offerLine } from '@/lib/recruitment/candidate';
import { index } from '@/routes/tenant/recruitment/offers';
import type { ProfileOfferSection } from '@/types';

/**
 * The latest version of the offer of the application in focus, with the way to its page in «Ofertas»; «Hacer oferta»
 * while the application is in the process with none in play; and «Contratar» once the candidate accepted it.
 */
export default function CandidateProfileOffer({
    applicationId,
    name,
    section,
}: {
    applicationId: string | null;
    name: string;
    section: ProfileOfferSection;
}) {
    const {
        offer,
        offerId,
        offerDraft: draft,
        canOffer,
        today,
        hire,
    } = section;
    const tenant = useTenantSlug();
    const [open, setOpen] = useState(false);
    const canDraft = canOffer && draft !== null && applicationId !== null;

    if (offer === null && !canDraft) {
        return null;
    }

    return (
        <CandidateProfileSection
            id="offer"
            title="Oferta"
            description={
                offer === null
                    ? 'Si el salario sale del rango de la vacante, alguien con «Aprobar ofertas» la aprueba antes de enviarla.'
                    : undefined
            }
        >
            {offer !== null && offerId !== null && (
                <p className="text-sm">
                    {offerLine(offer)} ·{' '}
                    <Link
                        href={index.url(tenant, {
                            query: { tab: 'all', offer: offerId },
                        })}
                        className="font-medium text-primary hover:underline"
                    >
                        Ver en Ofertas
                    </Link>
                </p>
            )}
            <CandidateProfileHire
                applicationId={applicationId}
                name={name}
                hire={canOffer ? hire : null}
            />
            {canDraft && (
                <>
                    <Button
                        variant="outline"
                        className="self-start"
                        onClick={() => setOpen(true)}
                    >
                        Hacer oferta
                    </Button>
                    <OfferTermsSheet
                        target={{ application: applicationId }}
                        terms={draft}
                        today={today}
                        open={open}
                        onOpenChange={setOpen}
                    />
                </>
            )}
        </CandidateProfileSection>
    );
}
