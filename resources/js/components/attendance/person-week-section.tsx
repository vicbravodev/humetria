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
import { disputeWords, emptyWeek } from '@/lib/attendance/person-words';
import { personTrack } from '@/lib/attendance/person';
import { weekToResolve } from '@/lib/attendance/person-summary';
import { legendItems } from '@/lib/attendance/report-week';
import { weekTitle } from '@/lib/attendance/week-text';
import { show } from '@/routes/tenant/attendance/people';
import type { AttendancePersonProps } from '@/types';

/**
 * «Semana» of a person (board Persona): the week and the person's answer to it, said once for the week (a day is not
 * confirmed), and whether it was given with the badge and the PIN at the center's tablet (criterio 6.1, never the badge); the table of its days first, then its three figures and the guide to la línea del día. A week with no marks
 * says so, with the way to the schedule; a week away says the person had nothing to answer.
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
    const dispute = disputeWords(week);
    const empty = emptyWeek(
        week.status,
        person.name,
        weekTitle(week.start, week.end),
    );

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
                        {week.answeredWithBadge && (
                            <span className="text-muted-foreground">
                                con gafete y PIN en la tableta del centro
                            </span>
                        )}
                        {week.answerActa !== null &&
                            (week.answerActa.url === null ? (
                                <span className="break-words text-muted-foreground">
                                    {week.answerActa.label}
                                </span>
                            ) : (
                                <a
                                    href={week.answerActa.url}
                                    className="inline-flex min-h-11 items-center font-medium break-words text-primary underline-offset-4 hover:underline"
                                >
                                    {week.answerActa.label}
                                </a>
                            ))}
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
            {dispute !== null && (
                <Notice tone={dispute.tone}>{dispute.text}</Notice>
            )}
            {marked.length === 0 ? (
                <EmptyState
                    icon={CalendarX}
                    title={empty.title}
                    action={
                        <Button variant="outline" onClick={onSchedule}>
                            Ver su horario
                        </Button>
                    }
                >
                    {empty.text}
                </EmptyState>
            ) : (
                <PersonDays
                    days={week.days}
                    requests={week.requests}
                    person={{ ...person, canManage: props.canManage }}
                />
            )}
            <PersonKpis week={week} weeks={props.weeks} />
            <TrackLegend items={legendItems(marked.map(personTrack))} />
        </div>
    );
}
