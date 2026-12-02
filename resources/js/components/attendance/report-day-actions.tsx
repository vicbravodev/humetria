import { usePage } from '@inertiajs/react';
import ReportAddEndSheet from '@/components/attendance/report-add-end-sheet';
import ReportCorrectSheet from '@/components/attendance/report-correct-sheet';
import { Badge } from '@/components/ui/badge';
import { confirmationBadge } from '@/lib/attendance/report';
import { openStart } from '@/lib/attendance/report-add-end';
import type { ReportDay, ReportPerson } from '@/types';

/**
 * The answer to a day's week and what RH may do with the day: add the end it misses (whoever manages attendance, ASI-M6)
 * and correct one of its marks.
 */
export default function ReportDayActions({
    day,
    person,
}: {
    day: ReportDay;
    person: Pick<ReportPerson, 'id' | 'name' | 'jobTitle' | 'active'>;
}) {
    const badge = confirmationBadge(day.confirmation);
    const start = openStart(day);
    const canManage = usePage().props.tenant?.can.manage_attendance === true;
    const marks = day.marks ?? [];

    return (
        <div className="flex flex-col items-start gap-2">
            {badge !== null && (
                <Badge variant={badge.variant}>{badge.label}</Badge>
            )}
            {canManage && start !== null && (
                <div className="print:hidden">
                    <ReportAddEndSheet
                        person={person}
                        date={day.date}
                        start={start}
                        timezone={day.timezone ?? ''}
                    />
                </div>
            )}
            {marks.length > 0 && (
                <div className="print:hidden">
                    <ReportCorrectSheet date={day.date} marks={marks} />
                </div>
            )}
        </div>
    );
}
