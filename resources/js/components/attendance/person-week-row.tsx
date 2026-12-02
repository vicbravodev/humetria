import { Link } from '@inertiajs/react';
import PersonWeekNotes from '@/components/attendance/person-week-notes';
import ResolveDisputeSheet from '@/components/attendance/resolve-dispute-sheet';
import Initials from '@/components/humetria/initials';
import WeekRibbon from '@/components/humetria/week-ribbon';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { TableCell, TableRow } from '@/components/ui/table';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import {
    hoursSplit,
    overviewRibbon,
    weekBadge,
} from '@/lib/attendance/overview';
import { index as schedules } from '@/routes/tenant/attendance/schedules';
import type { OverviewPerson } from '@/types';

/**
 * One person's week (board A1): who and where, the ribbon of their days with the hours and the overtime, what warns RH
 * (the limits broken, the week near the cap, no agreed schedule), the days away with vacations or a leave, their answer and the next step: fixing the schedule
 * when they have none, since without it they are held to 8 h a day with no rest day, or resolving the week they disputed.
 */
export default function PersonWeekRow({
    person,
    over,
    canManage,
}: {
    person: OverviewPerson;
    over: boolean;
    canManage: boolean;
}) {
    const tenantSlug = useTenantSlug();
    const badge = weekBadge(person.status, over);
    const hours = hoursSplit(
        person.ordinaryMinutes,
        person.overtimeMinutes,
        person.restDayMinutes,
    );
    const toSchedule = schedules(tenantSlug, {
        query: { status: 'unscheduled', q: person.name },
    });

    return (
        <TableRow>
            <TableCell className="min-w-48 whitespace-normal @max-4xl:w-full @4xl:w-1/3 @6xl:whitespace-nowrap">
                <div className="flex items-center gap-3">
                    <Initials name={person.name} />
                    <div className="flex min-w-0 flex-col">
                        <span className="font-medium">{person.name}</span>
                        <span className="text-caption text-muted-foreground">
                            {`${person.jobTitle} · ${person.center}${person.active ? '' : ' · Dada de baja'}`}
                        </span>
                    </div>
                </div>
            </TableCell>
            <TableCell>
                <div className="flex items-center gap-3">
                    <WeekRibbon days={overviewRibbon(person)} />
                    <div className="flex flex-col whitespace-nowrap tabular-nums">
                        <span
                            className={
                                hours.total === 'Sin horas'
                                    ? 'text-muted-foreground'
                                    : 'font-semibold'
                            }
                        >
                            {hours.total}
                        </span>
                        <span className="text-caption whitespace-normal text-muted-foreground @6xl:whitespace-nowrap">
                            {hours.extra ?? ' '}
                        </span>
                    </div>
                </div>
            </TableCell>
            <TableCell className="min-w-40 whitespace-normal">
                <PersonWeekNotes
                    person={person}
                    scheduleHref={toSchedule.url}
                />
            </TableCell>
            <TableCell>
                <Badge variant={badge.variant}>{badge.label}</Badge>
            </TableCell>
            <TableCell className="text-right">
                {canManage &&
                    person.status === 'disputed' &&
                    person.dispute !== null && (
                        <ResolveDisputeSheet
                            name={person.name}
                            dispute={person.dispute}
                        />
                    )}
                {!person.hasSchedule && person.status !== 'disputed' && (
                    <Button asChild size="sm" variant="outline">
                        <Link href={toSchedule}>Fijar horario</Link>
                    </Button>
                )}
            </TableCell>
        </TableRow>
    );
}
