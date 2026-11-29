import { Link } from '@inertiajs/react';
import CandidateProfileSection from '@/components/recruitment/candidate-profile-section';
import { Badge } from '@/components/ui/badge';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { applicationLine, dispositionTag } from '@/lib/recruitment/candidate';
import { show } from '@/routes/tenant/recruitment/candidates';
import type { ProfileApplication, ProfileOffer } from '@/types';

/** Every application of the person; the page is about the one marked, and another opens with its own history. */
export default function CandidateProfileApplications({
    candidateId,
    applications,
    offer,
}: {
    candidateId: string;
    applications: ProfileApplication[];
    /** The offer of the application in focus: once accepted, its line says so. */
    offer: ProfileOffer | null;
}) {
    const tenantSlug = useTenantSlug();
    const accepted = offer?.status === 'accepted';

    return (
        <CandidateProfileSection id="applications" title="Postulaciones">
            <ul className="flex flex-col">
                {applications.map((application) => {
                    const tag = dispositionTag(application.disposition);

                    return (
                        <li
                            key={application.id}
                            className="flex items-center justify-between gap-3 border-t py-2.5"
                        >
                            <span className="flex min-w-0 flex-col">
                                {application.current ? (
                                    <span
                                        className="font-medium"
                                        aria-current="true"
                                    >
                                        {application.vacancyTitle}
                                    </span>
                                ) : (
                                    <Link
                                        href={show.url(
                                            {
                                                tenant: tenantSlug,
                                                candidate: candidateId,
                                            },
                                            {
                                                query: {
                                                    application: application.id,
                                                },
                                            },
                                        )}
                                        className="relative font-medium underline-offset-4 after:absolute after:inset-x-0 after:-inset-y-3.5 after:content-[''] hover:underline"
                                    >
                                        {application.vacancyTitle}
                                    </Link>
                                )}
                                <span className="text-sm text-muted-foreground">
                                    {applicationLine(
                                        application,
                                        application.current && accepted,
                                    )}
                                </span>
                            </span>
                            <Badge variant={tag.variant}>{tag.label}</Badge>
                        </li>
                    );
                })}
            </ul>
        </CandidateProfileSection>
    );
}
