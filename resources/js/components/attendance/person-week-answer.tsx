import { Link } from '@inertiajs/react';
import ResolveDisputeSheet from '@/components/attendance/resolve-dispute-sheet';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { weekBadge } from '@/lib/attendance/overview';
import type { OverviewPerson } from '@/types';

/**
 * Where a person stands with the week and, under it, the next step: resolving the week they disputed, or fixing a schedule
 * for whoever has none at all.
 */
export default function PersonWeekAnswer({
    person,
    over,
    canManage,
    scheduleHref,
}: {
    person: OverviewPerson;
    over: boolean;
    canManage: boolean;
    scheduleHref: string;
}) {
    const badge = weekBadge(person.status, over);
    const disputed = person.status === 'disputed';
    const unscheduled = !person.hasSchedule && person.scheduleStartsOn === null;

    return (
        <div className="flex flex-col items-start gap-2">
            <Badge variant={badge.variant}>{badge.label}</Badge>
            {canManage && disputed && person.dispute !== null && (
                <ResolveDisputeSheet
                    name={person.name}
                    dispute={person.dispute}
                />
            )}
            {unscheduled && !disputed && (
                <Button asChild size="sm" variant="outline">
                    <Link href={scheduleHref}>Fijar horario</Link>
                </Button>
            )}
        </div>
    );
}
