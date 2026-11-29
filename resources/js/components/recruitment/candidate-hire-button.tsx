import { useState } from 'react';
import ConfirmDialog from '@/components/humetria/confirm-dialog';
import CandidateProfileHireDialog from '@/components/recruitment/candidate-profile-hire-dialog';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { hireBlocked, hireDescription } from '@/lib/recruitment/hire';
import { store } from '@/routes/tenant/recruitment/hires';
import type { ProfileHire } from '@/types';

/**
 * «Contratar» of an accepted offer: it asks before hiring; a hire, with the area and the person's sex; someone who already
 * works here is moved, with a confirmation alone. Disabled while the plan has no seats.
 */
export default function CandidateHireButton({
    applicationId,
    name,
    hire,
    variant = 'default',
}: {
    applicationId: string;
    name: string;
    hire: ProfileHire;
    variant?: 'default' | 'outline';
}) {
    const tenant = useTenantSlug();
    const [asking, setAsking] = useState(false);

    if (hire.internal) {
        return (
            <ConfirmDialog
                trigger={
                    <Button
                        variant={variant}
                        className="max-sm:h-11 max-sm:flex-1"
                    >
                        Contratar
                    </Button>
                }
                title={`¿Contratar a ${name}?`}
                description={hireDescription(true)}
                confirmLabel="Contratar"
                destructive={false}
                preserveScroll
                form={store.form({ tenant, application: applicationId })}
            />
        );
    }

    return (
        <>
            <Button
                variant={variant}
                className="max-sm:h-11 max-sm:flex-1"
                disabled={hireBlocked(hire)}
                onClick={() => setAsking(true)}
            >
                Contratar
            </Button>
            <CandidateProfileHireDialog
                open={asking}
                onOpenChange={setAsking}
                tenant={tenant}
                applicationId={applicationId}
                name={name}
                hire={hire}
            />
        </>
    );
}
