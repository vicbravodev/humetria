import { Link } from '@inertiajs/react';
import PersonAlsoMarksIn from '@/components/attendance/person-also-marks-in';
import PersonMarkingFacts from '@/components/attendance/person-marking-facts';
import Notice from '@/components/humetria/notice';
import StackedTable from '@/components/humetria/stacked-table';
import { Button } from '@/components/ui/button';
import {
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import {
    scheduleAction,
    scheduleCaption,
    scheduleRows,
} from '@/lib/attendance/person-summary';
import { cn } from '@/lib/utils';
import { index as schedules } from '@/routes/tenant/attendance/schedules';
import type { AttendancePersonProps } from '@/types';

/**
 * «Horario» of a person (board Persona): what was agreed each weekday beside what they did on average in the last four
 * weeks, warning where the start drifts more than 30 minutes; then where else they mark (4.2), how they mark (their phone, their
 * badge for the center's tablet) and whether they accepted the agreement.
 */
export default function PersonSchedule({
    props,
}: {
    props: Pick<
        AttendancePersonProps,
        | 'schedule'
        | 'person'
        | 'device'
        | 'badge'
        | 'agreementVersion'
        | 'agreementWithBadge'
        | 'agreementActa'
        | 'canManage'
        | 'alsoMarksIn'
    >;
}) {
    const tenantSlug = useTenantSlug();
    const { schedule, person } = props;
    const later = schedule.startsOn !== null;
    // Never had one: the only case where there is one to fix.
    const unscheduled = schedule.days === null && !later;
    const toSchedule = schedules(tenantSlug, {
        query: {
            q: person.name,
            ...(unscheduled ? { status: 'unscheduled' } : {}),
        },
    });

    return (
        <div className="flex flex-col gap-6">
            <section className="flex flex-col gap-4 card p-6">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div className="flex flex-col gap-1">
                        <h2 className="text-h3">
                            Horario pactado contra lo que hace
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            {scheduleCaption(schedule)} Junto a cada día, el
                            promedio de sus últimas 4 semanas.
                        </p>
                    </div>
                    <Button asChild variant="outline">
                        <Link href={toSchedule}>
                            {scheduleAction(schedule, props.canManage)}
                        </Link>
                    </Button>
                </div>
                {schedule.days === null && (
                    <Notice tone={later ? 'info' : 'warning'}>
                        {later
                            ? 'Esa semana se cuenta con 8 h al día y el domingo de descanso.'
                            : 'No tiene horario: se cuenta con 8 h al día y el domingo de descanso.'}
                    </Notice>
                )}
                <StackedTable>
                    <TableHeader className="bg-muted">
                        <TableRow>
                            <TableHead>Día</TableHead>
                            <TableHead>Pactado</TableHead>
                            <TableHead>Promedio real</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {scheduleRows(schedule).map((row) => (
                            <TableRow key={row.day}>
                                <TableCell className="font-medium max-md:w-full">
                                    {row.day}
                                </TableCell>
                                <TableCell className="tabular-nums">
                                    {row.planned}
                                </TableCell>
                                <TableCell
                                    className={cn(
                                        'tabular-nums',
                                        row.drift && 'text-warning-foreground',
                                    )}
                                >
                                    <span className="ph-mask">{row.real}</span>
                                    {row.days > 0 && (
                                        <span className="text-caption text-muted-foreground">{` · ${row.days} ${row.days === 1 ? 'día' : 'días'}`}</span>
                                    )}
                                    {row.drift && (
                                        <span className="block text-caption">
                                            Más de 30 min de diferencia al
                                            entrar
                                        </span>
                                    )}
                                </TableCell>
                            </TableRow>
                        ))}
                    </TableBody>
                </StackedTable>
            </section>
            <PersonAlsoMarksIn props={props} />
            <PersonMarkingFacts props={props} />
        </div>
    );
}
