import { Link } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { requestQuery, type QueueAt } from '@/lib/attendance/correction-queue';
import { index } from '@/routes/tenant/attendance/corrections';

const STEP = {
    previous: { label: 'Solicitud anterior', Icon: ChevronLeft },
    next: { label: 'Solicitud siguiente', Icon: ChevronRight },
} as const;

/** One arrow of the request in view: to the one before or after it on the page; off at the ends. */
export default function CorrectionStep({
    to,
    at,
    direction,
}: {
    to: string | null;
    at: QueueAt;
    direction: keyof typeof STEP;
}) {
    const tenantSlug = useTenantSlug();
    const { label, Icon } = STEP[direction];

    if (to === null) {
        return (
            <Button variant="ghost" size="icon" disabled aria-label={label}>
                <Icon aria-hidden />
            </Button>
        );
    }

    return (
        <Button asChild variant="ghost" size="icon">
            <Link
                href={index(tenantSlug, { query: requestQuery(at, to) })}
                only={['detail', 'selectedId']}
                preserveScroll
                preserveState
                aria-label={label}
            >
                <Icon aria-hidden />
            </Link>
        </Button>
    );
}
