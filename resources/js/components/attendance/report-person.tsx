import { ChevronRight, Printer } from 'lucide-react';
import ReportPersonNotices from '@/components/attendance/report-person-notices';
import ReportPersonWeek from '@/components/attendance/report-person-week';
import Initials from '@/components/humetria/initials';
import { Button } from '@/components/ui/button';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { lateCount } from '@/lib/attendance/late';
import {
    hasDayInProgress,
    personHours,
    personNotices,
} from '@/lib/attendance/report-person';
import { openWeeks, reportWeeks } from '@/lib/attendance/report-week';
import type { ReportPerson as Person } from '@/types';

/**
 * A person of the report, folded (persona → semana → día): who, their hours of the period, what an inspector should notice
 * and their own sheet to print; open, each of their weeks with its answer and its days.
 */
export default function ReportPerson({
    person,
    defaultOpen,
}: {
    person: Person;
    defaultOpen: boolean;
}) {
    const hours = personHours(person.days);
    const late = lateCount(person.days);
    const weeks = reportWeeks(person.days);
    const open = openWeeks(weeks);
    const days = `${person.days.length} ${person.days.length === 1 ? 'día' : 'días'}`;

    return (
        <Collapsible
            defaultOpen={defaultOpen}
            className="group/person border-t first:border-t-0"
        >
            <div className="flex flex-wrap items-center gap-x-4 gap-y-2 px-4 py-3 md:px-5">
                <CollapsibleTrigger className="flex min-h-11 min-w-0 flex-1 basis-72 items-center gap-3 rounded-md text-left focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring">
                    <ChevronRight
                        aria-hidden
                        className="size-4 shrink-0 text-muted-foreground transition-transform duration-base group-data-[state=open]/person:rotate-90"
                    />
                    <Initials name={person.name} />
                    {/* The hours drop under the name before the name would break a word a line (a phone). */}
                    <span className="flex min-w-0 flex-1 flex-wrap items-center gap-x-4 gap-y-1">
                        <span className="flex min-w-40 flex-1 flex-col">
                            <span className="font-medium">{person.name}</span>
                            <span className="text-caption text-muted-foreground">
                                {person.jobTitle}
                            </span>
                        </span>
                        <span className="ml-auto flex flex-col items-end text-right whitespace-nowrap tabular-nums">
                            <span className="font-semibold">{hours.total}</span>
                            <span className="text-caption text-muted-foreground">
                                {[days, hours.extra, late]
                                    .filter((part) => part !== null)
                                    .join(' · ')}
                            </span>
                        </span>
                    </span>
                </CollapsibleTrigger>
                <div className="flex flex-wrap items-center gap-3 pl-8 md:pl-0">
                    <ReportPersonNotices
                        notices={personNotices(person.days)}
                        inProgress={hasDayInProgress(person.days)}
                    />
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
            </div>
            <CollapsibleContent>
                {weeks.map((week) => (
                    <ReportPersonWeek
                        key={week.start}
                        week={week}
                        person={person}
                        defaultOpen={open.includes(week.start)}
                    />
                ))}
            </CollapsibleContent>
        </Collapsible>
    );
}
