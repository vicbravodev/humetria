import ReportDayActions from '@/components/attendance/report-day-actions';
import ReportDayNotes from '@/components/attendance/report-day-notes';
import ReportEvidence from '@/components/attendance/report-evidence';
import { Badge } from '@/components/ui/badge';
import { TableCell, TableRow } from '@/components/ui/table';
import { dayHours, dayTimes } from '@/lib/attendance/report';
import { lateLabel } from '@/lib/attendance/late';
import { absenceLabel, dayTitle, duration } from '@/lib/attendance/week-text';
import type { ReportDay, ReportPerson } from '@/types';

/**
 * One day of a person: its local start and end, breaks, hours as the law pays them, evidence, corrections and answer; a day
 * without its end lets whoever manages attendance add it (ASI-M6).
 */
export default function ReportDayRow({
    day,
    person,
}: {
    day: ReportDay;
    person: Pick<ReportPerson, 'id' | 'name' | 'jobTitle' | 'active'>;
}) {
    const late = lateLabel(day.lateMinutes);
    const away = absenceLabel(day.absence ?? null);

    return (
        <TableRow>
            <TableCell className="pl-8 font-medium whitespace-nowrap max-md:w-full">
                {dayTitle(day.date)}
            </TableCell>
            <TableCell className="whitespace-nowrap tabular-nums">
                {dayTimes(day)}
            </TableCell>
            <TableCell className="tabular-nums">
                <span className="text-muted-foreground md:hidden">Pausas </span>
                {day.breakMinutes === 0 ? '—' : duration(day.breakMinutes)}
            </TableCell>
            <TableCell className="tabular-nums">{dayHours(day)}</TableCell>
            <TableCell className="whitespace-nowrap">
                {day.evidence !== '' && <ReportEvidence level={day.evidence} />}
            </TableCell>
            <TableCell className="min-w-56 whitespace-normal max-md:w-full">
                {away !== null && (
                    <Badge variant="secondary" className="mr-1 mb-1">
                        {away}
                    </Badge>
                )}
                {late !== null && (
                    <Badge variant="warning" className="mb-1">
                        {late}
                    </Badge>
                )}
                <ReportDayNotes day={day} />
            </TableCell>
            <TableCell>
                <ReportDayActions day={day} person={person} />
            </TableCell>
        </TableRow>
    );
}
