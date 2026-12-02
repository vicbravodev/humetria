import { usePage } from '@inertiajs/react';
import ReportAddEndSheet from '@/components/attendance/report-add-end-sheet';
import { endText } from '@/lib/attendance/report';
import { openStart } from '@/lib/attendance/report-add-end';
import { duration } from '@/lib/attendance/week-text';
import type { ReportDay, ReportPerson } from '@/types';

/**
 * A day's start and end, and its breaks. A day without its end offers «Agregar la salida» right where the end is missing, to
 * whoever manages attendance (ASI-M6).
 */
export default function ReportDayRange({
    day,
    person,
}: {
    day: ReportDay;
    person: Pick<ReportPerson, 'id' | 'name' | 'jobTitle' | 'active'>;
}) {
    const canManage = usePage().props.tenant?.can.manage_attendance === true;
    const start = canManage ? openStart(day) : null;

    return (
        <div className="flex flex-col items-start gap-1.5 tabular-nums">
            {start === null ? (
                <span>
                    {day.start ?? '—'} – {endText(day)}
                </span>
            ) : (
                <>
                    <span>{day.start ?? '—'} –</span>
                    <span className="print:hidden">
                        <ReportAddEndSheet
                            person={person}
                            date={day.date}
                            start={start}
                            timezone={day.timezone ?? ''}
                        />
                    </span>
                </>
            )}
            {day.breakMinutes > 0 && (
                <span className="text-caption text-muted-foreground">
                    Pausa {duration(day.breakMinutes)}
                </span>
            )}
        </div>
    );
}
