import DayTrack from '@/components/attendance/day-track';
import EvidenceTally from '@/components/attendance/evidence-tally';
import ReportDayAway from '@/components/attendance/report-day-away';
import ReportDayRange from '@/components/attendance/report-day-range';
import ReportDayMenu from '@/components/attendance/report-day-menu';
import ReportDayNotes from '@/components/attendance/report-day-notes';
import ReportEvidence from '@/components/attendance/report-evidence';
import type { TrackWindow } from '@/lib/attendance/day-track';
import { qrTally, zoneTally } from '@/lib/attendance/person';
import { dayHours, isAwayOnly } from '@/lib/attendance/report';
import {
    DAY_GRID,
    dayZone,
    reportTrack,
    shortDay,
} from '@/lib/attendance/report-week';
import { dayTitle, duration } from '@/lib/attendance/week-text';
import { cn } from '@/lib/utils';
import type { ReportDay, ReportPerson } from '@/types';

/**
 * One day of a person (criterio 6.1): its local start and end in the zone it was read in, breaks, la línea del día on the
 * week's hours (wide screens), hours as criterio 2.9 splits them, evidence (its level, how many marks read the code and fell
 * in a zone, never where) and its notes. A day without its end offers
 * «Agregar la salida» right where the end is missing (ASI-M6); correcting a mark waits in its menu.
 */
export default function ReportDay({
    day,
    person,
    window,
}: {
    day: ReportDay;
    person: Pick<ReportPerson, 'id' | 'name' | 'jobTitle' | 'active'>;
    window: TrackWindow;
}) {
    if (isAwayOnly(day)) {
        return <ReportDayAway day={day} />;
    }

    const zone = dayZone(day.timezone);
    const marks = day.marks ?? [];
    const title = dayTitle(day.date);

    return (
        <div
            data-slot="report-day"
            className={cn(
                'relative grid grid-cols-2 items-center gap-x-4 gap-y-2 border-t px-4 py-3.5 lg:gap-x-6 lg:px-5',
                DAY_GRID,
            )}
        >
            <div className="col-span-2 flex flex-col pr-12 lg:col-span-1 lg:pr-0">
                <span className="font-medium">{shortDay(day.date)}</span>
                {zone !== null && (
                    <span className="text-caption text-muted-foreground tabular-nums">
                        {zone}
                    </span>
                )}
            </div>
            <ReportDayRange day={day} person={person} />
            <div className="hidden xl:block">
                <DayTrack
                    day={reportTrack(day)}
                    window={window}
                    label={title}
                />
            </div>
            <div className="flex flex-col lg:items-end lg:text-right">
                {day.workedMinutes > 0 && (
                    <strong className="font-semibold tabular-nums">
                        {duration(day.workedMinutes)}
                    </strong>
                )}
                <span className="text-caption text-muted-foreground">
                    {dayHours(day)}
                </span>
            </div>
            <div className="flex flex-col gap-1 text-sm">
                {day.evidence !== '' && <ReportEvidence level={day.evidence} />}
                {marks.length > 0 && (
                    <>
                        <EvidenceTally kind="qr" tally={qrTally(marks)} />
                        <EvidenceTally kind="zone" tally={zoneTally(marks)} />
                    </>
                )}
            </div>
            <div className="absolute top-2 right-2 lg:static print:hidden">
                <ReportDayMenu
                    label={`Acciones del ${title.toLowerCase()} de ${person.name}`}
                    date={day.date}
                    marks={marks}
                />
            </div>
            <ReportDayNotes day={day} />
        </div>
    );
}
