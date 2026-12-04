import { Link } from '@inertiajs/react';
import PersonWeekAnswer from '@/components/attendance/person-week-answer';
import PersonWeekNotes from '@/components/attendance/person-week-notes';
import Initials from '@/components/humetria/initials';
import { ribbonTips } from '@/lib/attendance/week-ribbon';
import WeekRibbon from '@/components/humetria/week-ribbon';
import { TableCell, TableRow } from '@/components/ui/table';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import {
    overviewRibbon,
    rowHours,
    scheduleSearch,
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
    const hours = rowHours(person, over);
    const toSchedule = schedules(tenantSlug, {
        query: scheduleSearch(person),
    });

    return (
        <TableRow>
            <TableCell className="whitespace-normal max-xl:w-full">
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
                <div className="flex items-center gap-3">
                    <WeekRibbon
                        days={overviewRibbon(person)}
                        tips={ribbonTips(overviewRibbon(person))}
                        labeled
                    />
                    <div className="flex flex-col whitespace-nowrap tabular-nums">
                        <span
                            className={
                                hours.total === 'Sin horas' ||
                                hours.total === '—'
                                    ? 'text-muted-foreground'
                                    : 'font-semibold'
                            }
                        >
                            {hours.total}
                        </span>
                        <span className="text-caption whitespace-normal text-muted-foreground xl:whitespace-nowrap">
                            {hours.extra ?? ' '}
                        </span>
                    </div>
                </div>
            </TableCell>
            <TableCell className="whitespace-normal xl:min-w-40">
                <PersonWeekNotes
                    person={person}
                    scheduleHref={toSchedule.url}
                />
            </TableCell>
            <TableCell>
                <PersonWeekAnswer
                    person={person}
                    over={over}
                    canManage={canManage}
                    scheduleHref={toSchedule.url}
                />
            </TableCell>
        </TableRow>
    );
}
