import { CalendarX } from 'lucide-react';
import PersonDays from '@/components/attendance/person-days';
import PersonKpis from '@/components/attendance/person-kpis';
import TrackLegend from '@/components/attendance/track-legend';
import WeekSwitch from '@/components/attendance/week-switch';
import EmptyState from '@/components/humetria/empty-state';
import Notice from '@/components/humetria/notice';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { weekBadge } from '@/lib/attendance/overview';
import { personTrack } from '@/lib/attendance/person';
import { weekToResolve } from '@/lib/attendance/person-summary';
import { legendItems } from '@/lib/attendance/report-week';
import { weekTitle } from '@/lib/attendance/week-text';
import { show } from '@/routes/tenant/attendance/people';
import type { AttendancePersonProps } from '@/types';

/**
 * «Semana» of a person (board Persona): the week and the person's answer to it, said once for the week (a day is not
 * confirmed); the table of its days first, then its three figures and the guide to la línea del día. A week with no marks
 * says so, with the way to the schedule.
 */
export default function PersonWeekSection({
    props,
    onSchedule,
}: {
    props: AttendancePersonProps;
    onSchedule: () => void;
}) {
    const tenantSlug = useTenantSlug();
    const { week, person } = props;
    const answer = weekBadge(week.status, week.status !== 'open');
    const resolve = weekToResolve(week.days, week.requests);
    const marked = week.days.filter((day) => day.marks.length > 0);

    return (
        <div className="flex flex-col gap-6">
            <div className="flex flex-wrap items-center justify-between gap-4">
                <div className="flex flex-col gap-2">
                    <h2 className="text-h3">
                        {weekTitle(week.start, week.end)}
                    </h2>
                    <div className="flex flex-wrap items-center gap-2 text-sm">
                        <span className="text-muted-foreground">
                            Respuesta de {person.name.split(' ')[0]}:
                        </span>
                        <Badge variant={answer.variant}>{answer.label}</Badge>
                        {resolve.count > 0 && (
                            <Badge variant="warning">
                                <span className="ph-mask">{`${resolve.count} por resolver`}</span>
                            </Badge>
                        )}
                    </div>
                </div>
                <WeekSwitch
                    week={week}
                    to={(start) =>
                        show(
                            { tenant: tenantSlug, employee: person.id },
                            { query: { week: start } },
                        )
                    }
                />
            </div>
            {week.disputeReason !== null && (
                <Notice tone={week.resolution === null ? 'warning' : 'info'}>
                    {`Objetó la semana: «${week.disputeReason}».`}
                    {week.resolution !== null &&
                        ` RH le respondió: «${week.resolution}».`}
                </Notice>
            )}
            {marked.length === 0 ? (
                <EmptyState
                    icon={CalendarX}
                    title="Sin marcas esta semana"
                    action={
                        <Button variant="outline" onClick={onSchedule}>
                            Ver su horario
                        </Button>
                    }
                >
                    {`${person.name} no marcó ${weekTitle(week.start, week.end).toLowerCase()}. Revisa si esos días le tocaba trabajar.`}
                </EmptyState>
            ) : (
                <PersonDays
                    days={week.days}
                    person={{ ...person, canManage: props.canManage }}
                />
            )}
            <PersonKpis week={week} weeks={props.weeks} />
            <TrackLegend items={legendItems(marked.map(personTrack))} />
        </div>
    );
}
