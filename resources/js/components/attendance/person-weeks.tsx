import { Link } from '@inertiajs/react';
import StackedTable from '@/components/humetria/stacked-table';
import WeekRibbon from '@/components/humetria/week-ribbon';
import { Badge } from '@/components/ui/badge';
import {
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { hoursSplit, weekBadge } from '@/lib/attendance/overview';
import { lineTodo, lineWarns } from '@/lib/attendance/person-summary';
import { weekCaption } from '@/lib/attendance/report-week';
import { dayTitle } from '@/lib/attendance/week-text';
import { ribbonTips } from '@/lib/attendance/week-ribbon';
import { cn } from '@/lib/utils';
import { show } from '@/routes/tenant/attendance/people';
import type { AttendancePersonProps } from '@/types';

/**
 * «Últimas semanas» (board Persona): a payroll's fortnight and a month at a glance, up to eight weeks from the one they
 * were hired in, one per row with the ribbon of its days, its hours, its overtime, what is left to resolve and the
 * person's answer; each week opens in «Semana».
 */
export default function PersonWeeks({
    weeks,
    since,
    person,
}: Pick<AttendancePersonProps, 'weeks' | 'person'> & {
    since: AttendancePersonProps['weeksSince'];
}) {
    const tenantSlug = useTenantSlug();

    return (
        <div className="flex flex-col gap-3">
            <div className="overflow-hidden card">
                <StackedTable below="xl">
                    <TableHeader className="bg-muted">
                        <TableRow>
                            <TableHead>Semana</TableHead>
                            <TableHead>Sus días</TableHead>
                            <TableHead className="text-right">Horas</TableHead>
                            <TableHead>Por resolver</TableHead>
                            <TableHead>Respuesta</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        {weeks.map((line) => {
                            const hours = hoursSplit(
                                line.ordinaryMinutes,
                                line.overtimeMinutes,
                                line.restDayMinutes,
                            );
                            const answer = weekBadge(
                                line.status,
                                line.status !== 'open',
                            );
                            const todo = lineTodo(line);

                            return (
                                <TableRow key={line.start}>
                                    <TableCell className="font-medium whitespace-normal max-xl:w-full">
                                        <Link
                                            href={show(
                                                {
                                                    tenant: tenantSlug,
                                                    employee: person.id,
                                                },
                                                { query: { week: line.start } },
                                            )}
                                            className="underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                        >
                                            {weekCaption(line.start, line.end)}
                                        </Link>
                                    </TableCell>
                                    <TableCell>
                                        <WeekRibbon
                                            days={line.days}
                                            labeled
                                            tips={ribbonTips(line.days)}
                                        />
                                    </TableCell>
                                    <TableCell className="tabular-nums xl:text-right">
                                        <span className="block font-semibold">
                                            {hours.total}
                                        </span>
                                        <span className="block text-caption text-muted-foreground">
                                            {hours.extra ?? ''}
                                        </span>
                                    </TableCell>
                                    <TableCell
                                        className={cn(
                                            'whitespace-normal',
                                            lineWarns(line)
                                                ? 'text-warning-foreground'
                                                : 'text-muted-foreground',
                                        )}
                                    >
                                        {todo}
                                    </TableCell>
                                    <TableCell>
                                        <Badge variant={answer.variant}>
                                            {answer.label}
                                        </Badge>
                                    </TableCell>
                                </TableRow>
                            );
                        })}
                    </TableBody>
                </StackedTable>
            </div>
            <p className="text-caption text-muted-foreground">
                Cada barra es un día, de lunes a domingo; su altura es lo que
                trabajó, y el color del final, su tiempo extra. Una semana «Sin
                marcas» no se puede confirmar.
                {since !== null && (
                    <span className="ph-mask">
                        {` Empieza en la semana de su ingreso (${dayTitle(since).toLowerCase()}).`}
                    </span>
                )}
            </p>
        </div>
    );
}
