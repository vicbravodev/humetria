import { Link } from '@inertiajs/react';
import PersonWeekNotes from '@/components/attendance/person-week-notes';
import ResolveDisputeSheet from '@/components/attendance/resolve-dispute-sheet';
import Initials from '@/components/humetria/initials';
import { ribbonTips } from '@/lib/attendance/week-ribbon';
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
import { show } from '@/routes/tenant/attendance/people';
import { index as schedules } from '@/routes/tenant/attendance/schedules';
import type { OverviewPerson } from '@/types';

/**
 * One person's week (board A1): who and where (the name opens their page, on this week), the ribbon of their days with the hours and the overtime, what warns RH
 * (the limits broken, the week near the cap, no agreed schedule), the days away with vacations or a leave, their answer with, under it, the next step: fixing the schedule
 * when they have none, since without it they are held to 8 h a day with no rest day, or resolving the week they disputed.
 */
export default function PersonWeekRow({
    person,
    over,
    canManage,
    weekStart,
}: {
    person: OverviewPerson;
    over: boolean;
    canManage: boolean;
    /** The week in view: the person's page opens on it. */
    weekStart: string;
}) {
    const tenantSlug = useTenantSlug();
    const badge = weekBadge(person.status, over);
    const hours = hoursSplit(person.ordinaryMinutes, person.overtimeMinutes);
    const toSchedule = schedules(tenantSlug, {
        query: { status: 'unscheduled', q: person.name },
    });

    return (
        <TableRow>
            <TableCell className="whitespace-normal max-md:w-full">
                <div className="flex items-center gap-3">
                    <Initials name={person.name} />
                    <div className="flex min-w-0 flex-col">
                        <Link
                            href={show(
                                { tenant: tenantSlug, employee: person.id },
                                { query: { week: weekStart } },
                            )}
                            className="inline-flex min-h-11 items-center self-start font-medium underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring md:min-h-0"
                        >
                            {person.name}
                        </Link>
                        <span className="text-caption text-muted-foreground">
                            {`${person.jobTitle} · ${person.center}${person.active ? '' : ' · Dada de baja'}`}
                        </span>
                    </div>
                </div>
            </TableCell>
            <TableCell>
                {/* Under 1280 px the hours go under the ribbon: four columns fit beside the sidebar without scrolling. */}
                <div className="flex items-start gap-x-3 gap-y-1 max-xl:flex-col xl:items-center">
                    <WeekRibbon
                        days={overviewRibbon(person)}
                        tips={ribbonTips(overviewRibbon(person))}
                        labeled
                    />
                    <div className="flex flex-col whitespace-nowrap tabular-nums">
                        <span
                            className={
                                person.ordinaryMinutes +
                                    person.overtimeMinutes ===
                                0
                                    ? 'text-muted-foreground'
                                    : 'font-semibold'
                            }
                        >
                            {hours.total}
                        </span>
                        <span className="text-caption text-muted-foreground">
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
                <div className="flex flex-col items-start gap-2">
                    <Badge variant={badge.variant}>{badge.label}</Badge>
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
                </div>
            </TableCell>
        </TableRow>
    );
}
