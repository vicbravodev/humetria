import { Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import Initials from '@/components/humetria/initials';
import { Badge } from '@/components/ui/badge';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import {
    askText,
    CORRECTION_GRID,
    requestQuery,
    waitText,
    waitUrgency,
    type QueueAt,
} from '@/lib/attendance/correction-queue';
import { cn } from '@/lib/utils';
import { index } from '@/routes/tenant/attendance/corrections';
import type { CorrectionRow } from '@/types';

const RESOLVED = {
    approved: { label: 'Aprobada', variant: 'success' },
    partial: { label: 'Aprobada en parte', variant: 'warning' },
    rejected: { label: 'Rechazada', variant: 'secondary' },
} as const;

/** Below 1240 px the request opens in place of the list: start it from its top. Beside the list it is already in view. */
function showRequest(): void {
    if (!window.matchMedia('(min-width: 1240px)').matches) {
        window.scrollTo({ top: 0 });
    }
}

/**
 * One person's day of the queue, the whole row a link: who, what they ask from what to what, and how long it waits with what
 * that wait means (new, waiting, more than three days); once resolved, how it ended.
 */
export default function CorrectionListItem({
    correction,
    selected,
    at,
}: {
    correction: CorrectionRow;
    selected: boolean;
    at: QueueAt;
}) {
    const tenantSlug = useTenantSlug();
    const ask = askText(correction);
    const chip =
        correction.status === 'pending'
            ? waitUrgency(correction.ageDays)
            : RESOLVED[correction.status];

    return (
        <li>
            <Link
                href={index(tenantSlug, {
                    query: requestQuery(at, correction.id),
                })}
                only={['detail', 'selectedId']}
                preserveScroll
                preserveState
                onSuccess={showRequest}
                aria-current={selected ? 'true' : undefined}
                className={cn(
                    CORRECTION_GRID,
                    'flex min-h-18 flex-col py-4 transition-colors duration-instant hover:bg-muted focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-ring @xl:grid',
                    selected && 'bg-accent hover:bg-accent',
                )}
            >
                <span className="flex min-w-0 items-center gap-3">
                    <Initials name={correction.person.name} />
                    <span className="flex min-w-0 flex-col">
                        <strong className="font-medium">
                            {correction.person.name}
                        </strong>
                        <span className="text-caption text-muted-foreground">
                            {correction.person.jobTitle}
                        </span>
                    </span>
                </span>
                <span className="flex min-w-0 flex-col">
                    <span className="font-medium">{ask.title}</span>
                    <span className="text-sm text-muted-foreground tabular-nums">
                        {ask.change}
                    </span>
                </span>
                <span className="flex flex-wrap items-center gap-x-2 gap-y-1 @xl:flex-col @xl:items-start">
                    {correction.status === 'pending' && (
                        <span className="tabular-nums">
                            {waitText(correction.ageDays)}
                        </span>
                    )}
                    <Badge variant={chip.variant}>{chip.label}</Badge>
                </span>
                <ChevronRight
                    aria-hidden
                    className="hidden size-5 text-muted-foreground @xl:block"
                />
            </Link>
        </li>
    );
}
