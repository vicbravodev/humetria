import { Head } from '@inertiajs/react';
import PortalAcknowledged from '@/components/seating/portal-acknowledged';
import PortalAcknowledgment from '@/components/seating/portal-acknowledgment';
import type { PortalAcknowledgment as Pending } from '@/types';

/** The result of the person's assessment and its confirmation, on a screen of its own behind the proof (finding 34). */
export default function SeatingPortalAcknowledgment({
    slug,
    company,
    acknowledgment,
    acknowledgedOn,
    hasKey,
    signUrl,
    actaUrl,
}: {
    slug: string;
    company: string;
    /** The assessment waiting for the person's confirmation, if any. */
    acknowledgment: Pending | null;
    /** When the person confirmed their current assessment, if they did. */
    acknowledgedOn: string | null;
    /** Whether the person has a key in use: with one, the risks are signed (spec «Firma por documento» §7). */
    hasKey: boolean;
    /** Where the pending acknowledgment is signed; null once given. */
    signUrl: string | null;
    /** The acta of the signed acknowledgment; null for a confirmation without a signature. */
    actaUrl: string | null;
}) {
    return (
        <>
            <Head title="Resultado de su evaluación" />
            {acknowledgment !== null && signUrl !== null ? (
                <PortalAcknowledgment
                    slug={slug}
                    company={company}
                    pending={acknowledgment}
                    hasKey={hasKey}
                    signUrl={signUrl}
                />
            ) : (
                acknowledgedOn !== null && (
                    <PortalAcknowledged
                        slug={slug}
                        company={company}
                        acknowledgedOn={acknowledgedOn}
                        actaUrl={actaUrl}
                    />
                )
            )}
        </>
    );
}
