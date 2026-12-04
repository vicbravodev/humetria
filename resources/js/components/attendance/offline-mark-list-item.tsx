import { Link } from '@inertiajs/react';
import OfflineMarkChoice from '@/components/attendance/offline-mark-choice';
import Initials from '@/components/humetria/initials';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import {
    OFFLINE_GRID,
    offlineKnown,
    requestQuery,
    type QueueAt,
} from '@/lib/attendance/correction-queue';
import { waitingFor } from '@/lib/attendance/corrections';
import { markName } from '@/lib/attendance/next-step';
import { flagText } from '@/lib/attendance/offline-marks';
import { shortDay } from '@/lib/attendance/report-week';
import { cn } from '@/lib/utils';
import { index } from '@/routes/tenant/attendance/corrections';
import type { OfflineMarkRow } from '@/types';

/** Below 1240 px the mark opens in place of the list: start it from its top. Beside the list it is already in view. */
function showMark(): void {
    if (!window.matchMedia('(min-width: 1240px)').matches) {
        window.scrollTo({ top: 0 });
    }
}

/**
 * One mark to verify, the row a link: who, the mark and its day, what is known of its time and its flags in words. The box
 * beside it (only for whoever resolves) chooses it to mark correct with others, and only when it brings no flag.
 */
export default function OfflineMarkListItem({
    row,
    selected,
    choice,
    at,
}: {
    row: OfflineMarkRow;
    selected: boolean;
    /** Null for whoever only views: no box. */
    choice: { checked: boolean; onCheck: (checked: boolean) => void } | null;
    at: QueueAt;
}) {
    const tenantSlug = useTenantSlug();
    const [date = '', time = ''] = row.countedAt.split(' ');
    const flagged = row.flags.length > 0;

    return (
        <li className={cn('flex items-start', selected && 'bg-accent')}>
            {choice !== null && (
                <OfflineMarkChoice
                    name={row.person.name}
                    flagged={flagged}
                    {...choice}
                />
            )}
            <Link
                href={index(tenantSlug, { query: requestQuery(at, row.id) })}
                only={['detail', 'selectedId']}
                preserveScroll
                preserveState
                onSuccess={showMark}
                aria-current={selected ? 'true' : undefined}
                className={cn(
                    OFFLINE_GRID,
                    'flex min-h-18 min-w-0 flex-1 flex-col py-4 pr-5 transition-colors duration-instant hover:bg-muted focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-ring @xl:pr-6',
                    choice !== null ? 'pl-1' : 'pl-5 @xl:pl-6',
                    selected && 'hover:bg-accent',
                )}
            >
                <span className="flex min-w-0 items-center gap-3">
                    <Initials name={row.person.name} />
                    <span className="flex min-w-0 flex-col">
                        <strong className="font-medium">
                            {row.person.name}
                        </strong>
                        <span className="text-caption text-muted-foreground">
                            {row.person.jobTitle}
                        </span>
                    </span>
                </span>
                <span className="flex flex-col">
                    <strong className="font-medium tabular-nums">
                        {markName(row.type)} {time}
                    </strong>
                    <span className="text-caption text-muted-foreground">
                        {shortDay(date)}
                    </span>
                </span>
                <span className="flex flex-col text-sm text-muted-foreground tabular-nums">
                    <span>{offlineKnown(row)}</span>
                    <span>Llegó {waitingFor(row.ageDays)}</span>
                </span>
                <span
                    className={cn(
                        'text-sm',
                        flagged ? 'font-medium' : 'text-muted-foreground',
                    )}
                >
                    {flagged ? row.flags.map(flagText).join(' · ') : 'Ninguna'}
                </span>
            </Link>
        </li>
    );
}
