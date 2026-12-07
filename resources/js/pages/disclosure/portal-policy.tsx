import { Head } from '@inertiajs/react';
import PolicyAccordion from '@/components/disclosure/policy-accordion';
import PortalConfirmed from '@/components/disclosure/portal-confirmed';
import PortalPolicyAction from '@/components/disclosure/portal-policy-action';
import PortalPolicyIntro from '@/components/disclosure/portal-policy-intro';
import WorkerFrame from '@/components/worker-frame';
import { home } from '@/routes/worker';
import type { PortalPolicyProps } from '@/types';

/**
 * The policy of the person's center: the context in a line, the whole text folded by section and, while pending, the
 * signature stuck to the foot (board Politica/PoliticaNueva): with a key, the way to sign it; without one, the confirmation
 * without a signature. Signed, their acta.
 */
export default function PortalPolicy({
    slug,
    company,
    policy,
    acknowledgment,
    hasKey,
    signUrl,
}: PortalPolicyProps) {
    const pending = acknowledgment?.state === 'pending';
    // The server gives where to sign only while the policy in force is pending.
    const action =
        signUrl === null || acknowledgment === null ? undefined : (
            <PortalPolicyAction
                slug={slug}
                documentId={acknowledgment.documentId}
                signUrl={signUrl}
                hasKey={hasKey}
            />
        );

    return (
        <WorkerFrame company={company} back={home.url(slug)} actions={action}>
            <Head title="La política de prevención" />
            <PortalPolicyIntro
                company={company}
                version={policy?.version ?? null}
                publishedOn={policy?.publishedOn}
                pending={pending}
            />
            {policy !== null && (
                <>
                    {acknowledgment?.state === 'confirmed' && (
                        <PortalConfirmed
                            on={acknowledgment.on}
                            actaUrl={acknowledgment.actaUrl}
                        />
                    )}
                    <PolicyAccordion sections={policy.sections} />
                </>
            )}
        </WorkerFrame>
    );
}
