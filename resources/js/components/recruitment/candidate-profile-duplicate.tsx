import { Link, router, usePage } from '@inertiajs/react';
import Notice from '@/components/humetria/notice';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { merge, show } from '@/routes/tenant/recruitment/candidates';

/**
 * A public application came with the email of a candidate the company already had (I2): the form proves nothing about who
 * sent it, so it never wrote onto them and became this candidate. RH sees whose email it is and, if it is the same person,
 * joins this one into theirs.
 */
export default function CandidateProfileDuplicate({
    candidateId,
}: {
    candidateId: string;
}) {
    const tenant = useTenantSlug();
    const { canMerge, duplicateOf } = usePage<{
        canMerge: boolean;
        /** The candidate whose email this possible duplicate came with; null for anyone else. */
        duplicateOf: { id: string; name: string } | null;
    }>().props;

    if (duplicateOf === null) {
        return null;
    }

    return (
        <Notice
            action={
                canMerge && (
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() =>
                            router.post(
                                merge.url({ tenant, candidate: candidateId }),
                                { into: duplicateOf.id },
                            )
                        }
                    >
                        Unir las dos candidaturas
                    </Button>
                )
            }
        >
            <strong>Posible duplicado.</strong> Esta postulación llegó con el
            correo de{' '}
            <Link
                href={show.url({ tenant, candidate: duplicateOf.id })}
                className="font-medium underline"
            >
                {duplicateOf.name}
            </Link>
            . Si es la misma persona, une las dos candidaturas.
        </Notice>
    );
}
