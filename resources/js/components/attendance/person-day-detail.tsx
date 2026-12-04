import { useState } from 'react';
import DayTrack from '@/components/attendance/day-track';
import DayTrackAxis from '@/components/attendance/day-track-axis';
import MarkEvidenceTable from '@/components/attendance/mark-evidence-table';
import MarkMapDialog from '@/components/attendance/mark-map-dialog';
import ReportAddEndSheet from '@/components/attendance/report-add-end-sheet';
import ReportCorrectSheet from '@/components/attendance/report-correct-sheet';
import { Button } from '@/components/ui/button';
import type { TrackWindow } from '@/lib/attendance/day-track';
import { dayMarks, personTrack } from '@/lib/attendance/person';
import { dayTitle } from '@/lib/attendance/week-text';
import type { AttendancePersonProps, PersonDay } from '@/types';

/**
 * A day opened under its row: la línea del día at full width with each mark named, the table of its marks with how each
 * was taken, and what RH may do with it (correct a mark, add the end it misses), in outline: nothing here is the page's
 * main step.
 */
export default function PersonDayDetail({
    day,
    window,
    person,
}: {
    day: PersonDay;
    window: TrackWindow;
    person: AttendancePersonProps['person'] & { canManage: boolean };
}) {
    const [correcting, setCorrecting] = useState(false);
    const title = dayTitle(day.date);
    const marks = dayMarks(day);
    const start = day.missingEnd
        ? marks.findLast((mark) => mark.type === 'start')
        : undefined;

    if (day.marks.length === 0) {
        return (
            <p className="px-4 py-4 text-sm text-muted-foreground md:px-5">
                {title}: sin marcas.
            </p>
        );
    }

    return (
        <div className="flex flex-col gap-4 bg-accent px-4 py-4 md:px-5">
            <div className="@container flex flex-col gap-1">
                <DayTrackAxis window={window} />
                <DayTrack
                    day={personTrack(day)}
                    window={window}
                    size="md"
                    label={title}
                />
            </div>
            <MarkEvidenceTable
                marks={day.marks}
                action={(mark) =>
                    person.canManage && mark.located === true ? (
                        <MarkMapDialog mark={mark} />
                    ) : null
                }
            />
            {person.canManage && (
                <div className="flex flex-wrap items-center gap-2">
                    <Button
                        size="sm"
                        variant="outline"
                        onClick={() => setCorrecting(true)}
                    >
                        Corregir una marca
                    </Button>
                    {start !== undefined && (
                        <ReportAddEndSheet
                            person={person}
                            date={day.date}
                            start={start}
                            timezone=""
                        />
                    )}
                    <ReportCorrectSheet
                        date={day.date}
                        marks={marks}
                        open={correcting}
                        onOpenChange={setCorrecting}
                    />
                </div>
            )}
        </div>
    );
}
