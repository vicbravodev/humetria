import { Link } from '@inertiajs/react';
import InternalCapBadge from '@/components/attendance/internal-cap-badge';
import WeekRibbon from '@/components/humetria/week-ribbon';
import { Badge } from '@/components/ui/badge';
import { TableCell, TableRow } from '@/components/ui/table';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { hoursSplit, weekBadge } from '@/lib/attendance/overview';
import { lineTodo, lineWarns } from '@/lib/attendance/person-summary';
import { weekCaption } from '@/lib/attendance/report-week';
import { ribbonTips } from '@/lib/attendance/week-ribbon';
import { cn } from '@/lib/utils';
import { show } from '@/routes/tenant/attendance/people';
import type { PersonWeekLine } from '@/types';

/**
 * One of «Últimas semanas»: the week (it opens in «Semana»), the ribbon of its days, its hours and overtime, what is left to
 * resolve with, apart, the internal cap it went past (it only tells), and the person's answer.
 */
export default function PersonWeekLineRow({
    line,
    personId,
}: {
    line: PersonWeekLine;
    personId: string;
}) {
    const tenantSlug = useTenantSlug();
    const hours = hoursSplit(
        line.ordinaryMinutes,
        line.overtimeMinutes,
        line.restDayMinutes,
    );
    const answer = weekBadge(line.status, line.status !== 'open');

    return (
        <TableRow>
            <TableCell className="font-medium whitespace-normal max-xl:w-full">
                <Link
                    href={show(
                        { tenant: tenantSlug, employee: personId },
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
                <span className="block font-semibold">{hours.total}</span>
                <span className="block text-caption text-muted-foreground">
                    {hours.extra ?? ''}
                </span>
            </TableCell>
            <TableCell className="whitespace-normal">
                <div className="flex flex-wrap items-center gap-1.5">
                    <span
                        className={cn(
                            lineWarns(line)
                                ? 'text-warning-foreground'
                                : 'text-muted-foreground',
                        )}
                    >
                        {lineTodo(line)}
                    </span>
                    <InternalCapBadge hours={line.overInternalCap} />
                </div>
            </TableCell>
            <TableCell>
                <Badge variant={answer.variant}>{answer.label}</Badge>
            </TableCell>
        </TableRow>
    );
}
