import { ChevronRight } from 'lucide-react';
import DayTrackAxis from '@/components/attendance/day-track-axis';
import ReportDay from '@/components/attendance/report-day';
import WeekRibbon from '@/components/humetria/week-ribbon';
import { Badge } from '@/components/ui/badge';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { trackWindow } from '@/lib/attendance/day-track';
import { confirmationBadge } from '@/lib/attendance/report';
import {
    DAY_GRID,
    reportTrack,
    weekCaption,
    weekHours,
    type ReportWeek,
} from '@/lib/attendance/report-week';
import { ribbonTips } from '@/lib/attendance/week-ribbon';
import { cn } from '@/lib/utils';
import type { ReportPerson } from '@/types';

/**
 * A week of a person in the report: its hours as criterio 2.9 splits them, its ribbon and the person's answer to it, said
 * once for the week (a day is not confirmed; none for a week only away, nobody had to answer it); folded, its days on one axis of hours.
 */
export default function ReportPersonWeek({
    week,
    person,
    defaultOpen,
}: {
    week: ReportWeek;
    person: Pick<ReportPerson, 'id' | 'name' | 'jobTitle' | 'active'>;
    defaultOpen: boolean;
}) {
    const answer = confirmationBadge(week.answer);
    const window = trackWindow(week.days.map(reportTrack));
    const caption = weekCaption(week.start, week.end);

    return (
        <Collapsible defaultOpen={defaultOpen} className="group/week border-t">
            <div className="flex flex-wrap items-center gap-x-6 gap-y-3 bg-muted px-4 py-3 md:px-5">
                <CollapsibleTrigger className="flex min-h-11 min-w-0 flex-1 items-center gap-2 rounded-md text-left focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring">
                    <ChevronRight
                        aria-hidden
                        className="size-4 shrink-0 text-muted-foreground transition-transform duration-base group-data-[state=open]/week:rotate-90"
                    />
                    <span className="flex min-w-0 flex-col">
                        <span className="font-semibold">{caption}</span>
                        <span className="text-sm text-muted-foreground tabular-nums">
                            {weekHours(week.days)}
                        </span>
                    </span>
                </CollapsibleTrigger>
                <WeekRibbon
                    days={week.ribbon}
                    labeled
                    tips={ribbonTips(week.ribbon)}
                />
                {answer !== null && (
                    <div className="flex items-center gap-2 text-sm">
                        <span className="text-muted-foreground">
                            Respuesta de {person.name.split(' ')[0]}:
                        </span>
                        <Badge variant={answer.variant}>{answer.label}</Badge>
                    </div>
                )}
            </div>
            <CollapsibleContent>
                <div
                    aria-hidden
                    className={cn(
                        'hidden items-end gap-x-6 border-t px-5 py-2 text-caption text-muted-foreground md:grid',
                        DAY_GRID,
                    )}
                >
                    <span>Día</span>
                    <span>Entrada – salida</span>
                    <span className="hidden xl:block">
                        <DayTrackAxis window={window} />
                    </span>
                    <span className="text-right">Horas</span>
                    <span>Evidencia</span>
                    <span />
                </div>
                {week.days.map((day) => (
                    <ReportDay
                        key={day.date}
                        day={day}
                        person={person}
                        window={window}
                    />
                ))}
            </CollapsibleContent>
        </Collapsible>
    );
}
