import { Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { useEngagementRoutes } from '@/hooks/use-engagement-routes';
import { useTenantSlug } from '@/hooks/use-tenant-slug';

/** «Ver avance»: back to the survey while it is still open, from a result that waits for it to close. */
export default function SurveyProgressButton({
    surveyId,
}: {
    surveyId: string;
}) {
    const href = useEngagementRoutes().show.url([useTenantSlug(), surveyId]);

    return (
        <Button asChild variant="outline">
            <Link href={href}>Ver avance</Link>
        </Button>
    );
}
