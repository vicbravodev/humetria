import { Link } from '@inertiajs/react';
import CandidateHireButton from '@/components/recruitment/candidate-hire-button';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import type { ProfileLead } from '@/lib/recruitment/candidate';
import { index } from '@/routes/tenant/recruitment/offers';
import type { ProfileFocus, ProfileOfferSection } from '@/types';

/** The primary action of the header once there is an offer: «Contratar», «Ver oferta» or «Ver expediente de ingreso». */
export default function CandidateProfileLead({
    lead,
    focus,
    name,
    section,
    onboardingUrl,
}: {
    lead: ProfileLead;
    focus: ProfileFocus;
    name: string;
    section: ProfileOfferSection;
    onboardingUrl: string | null;
}) {
    const tenant = useTenantSlug();

    if (lead === 'hire' && section.hire !== null) {
        return (
            <CandidateHireButton
                applicationId={focus.id}
                name={name}
                hire={section.hire}
            />
        );
    }

    const offer =
        section.offerId === null
            ? null
            : index.url(tenant, {
                  query: { tab: 'all', offer: section.offerId },
              });
    const href = lead === 'onboarding' ? onboardingUrl : offer;

    return (
        href !== null && (
            <Button asChild className="max-sm:h-11 max-sm:flex-1">
                <Link href={href}>
                    {lead === 'onboarding'
                        ? 'Ver expediente de ingreso'
                        : 'Ver oferta'}
                </Link>
            </Button>
        )
    );
}
