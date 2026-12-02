import ReportDayRow from '@/components/attendance/report-day-row';
import ReportPersonNotices from '@/components/attendance/report-person-notices';
import Initials from '@/components/humetria/initials';
import WeekRibbon from '@/components/humetria/week-ribbon';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Printer } from 'lucide-react';
import { TableCell, TableRow } from '@/components/ui/table';
import { lateCount } from '@/lib/attendance/late';
import { confirmationBadge } from '@/lib/attendance/report';
import {
    answerOf,
    hasDayInProgress,
    personHours,
    personNotices,
    personRibbon,
} from '@/lib/attendance/report-person';
import type { ReportPerson } from '@/types';

/**
 * A person of the report (board A7): who, the ribbon of their week with their hours, what an inspector should notice and
 * the answer to their week; then each of their days in the period.
 */
export default function ReportPersonRows({ person }: { person: ReportPerson }) {
    const ribbon = personRibbon(person.days);
    const hours = personHours(person.days);
    const answer = confirmationBadge(answerOf(person.days));
    const late = lateCount(person.days);

    return (
        <>
            <TableRow className="bg-muted hover:bg-muted">
                <TableCell colSpan={2} className="max-md:w-full">
                    <div className="flex items-center gap-3">
                        <Initials name={person.name} />
                        <div className="flex min-w-0 flex-col">
                            <span className="font-medium">{person.name}</span>
                            <span className="text-caption text-muted-foreground">
                                {person.jobTitle} · {person.days.length}{' '}
                                {person.days.length === 1 ? 'día' : 'días'}
                                {late !== null && ` · ${late}`}
                            </span>
                        </div>
                    </div>
                </TableCell>
                <TableCell colSpan={2}>
                    <div className="flex items-center gap-3">
                        {ribbon !== null && <WeekRibbon days={ribbon} />}
                        <div className="flex flex-col whitespace-nowrap tabular-nums">
                            <span className="font-semibold">{hours.total}</span>
                            <span className="text-caption text-muted-foreground">
                                {hours.extra ?? ' '}
                            </span>
                        </div>
                    </div>
                </TableCell>
                <TableCell
                    colSpan={2}
                    className="whitespace-normal max-md:w-full"
                >
                    <ReportPersonNotices
                        notices={personNotices(person.days)}
                        inProgress={hasDayInProgress(person.days)}
                    />
                </TableCell>
                <TableCell>
                    <div className="flex flex-col items-start gap-2">
                        <Badge variant={answer.variant}>{answer.label}</Badge>
                        <Button
                            asChild
                            variant="outline"
                            size="sm"
                            className="print:hidden"
                        >
                            <a
                                href={person.printUrl}
                                target="_blank"
                                rel="noreferrer"
                                aria-label={`PDF de ${person.name}`}
                            >
                                <Printer aria-hidden />
                                Su PDF
                            </a>
                        </Button>
                    </div>
                </TableCell>
            </TableRow>
            {person.days.map((day) => (
                <ReportDayRow key={day.date} day={day} person={person} />
            ))}
        </>
    );
}
