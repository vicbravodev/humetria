import { Link, router, usePage } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { merge, show } from '@/routes/tenant/recruitment/candidates';

/**
 * The employee chosen in «Marcar como empleado interno» already has their candidacy (ruling R23): see it, or, for whoever
 * manages the privacy of candidates, join this one into it.
 */
export default function CandidateProfileExisting({
    candidateId,
    existingId,
    existingName,
}: {
    candidateId: string;
    existingId: string;
    existingName: string;
}) {
    const tenantSlug = useTenantSlug();
    const { canMerge } = usePage<{ canMerge: boolean }>().props;

    return (
        <div className="flex flex-col gap-2">
            <p className="text-sm text-destructive">
                Esa persona ya tiene su candidatura:{' '}
                <Link
                    href={show.url({
                        tenant: tenantSlug,
                        candidate: existingId,
                    })}
                    className="font-medium underline"
                >
                    Ver a {existingName}
                </Link>
            </p>
            {canMerge && (
                <Button
                    type="button"
                    variant="outline"
                    className="w-fit"
                    onClick={() =>
                        router.post(
                            merge.url({
                                tenant: tenantSlug,
                                candidate: candidateId,
                            }),
                            { into: existingId },
                        )
                    }
                >
                    Unir las dos candidaturas
                </Button>
            )}
        </div>
    );
}
