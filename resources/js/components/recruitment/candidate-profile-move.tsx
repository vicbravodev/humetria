import { router } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { move } from '@/routes/tenant/recruitment/applications';
import type { ProfileFocus } from '@/types';

/** «Mover a…»: the application in focus to its next stage, as from the board; its history keeps who moved it. */
export default function CandidateProfileMove({
    focus,
}: {
    focus: ProfileFocus | null;
}) {
    const tenantSlug = useTenantSlug();
    const next = focus?.nextStage ?? null;

    if (focus === null || next === null) {
        return null;
    }

    return (
        <Button
            className="max-sm:h-11 max-sm:flex-1"
            onClick={() =>
                router.post(
                    move.url({ tenant: tenantSlug, vacancy: focus.vacancyId }),
                    { application_ids: [focus.id], stage_id: next.id },
                    { preserveScroll: true },
                )
            }
        >
            Mover a {next.name}
        </Button>
    );
}
