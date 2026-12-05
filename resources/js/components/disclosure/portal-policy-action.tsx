import PortalConfirm from '@/components/disclosure/portal-confirm';
import PortalSignLink from '@/components/disclosure/portal-sign-link';

/**
 * What the person does with a pending policy, stuck to the foot: with a key, sign it; without one, confirm without a
 * signature, or sign once they create their key.
 */
export default function PortalPolicyAction({
    slug,
    documentId,
    signUrl,
    hasKey,
}: {
    slug: string;
    documentId: string;
    signUrl: string;
    hasKey: boolean;
}) {
    return hasKey ? (
        <PortalSignLink signUrl={signUrl} primary />
    ) : (
        <PortalConfirm slug={slug} documentId={documentId} signUrl={signUrl} />
    );
}
