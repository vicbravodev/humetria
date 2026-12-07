import { Clock, TriangleAlert } from 'lucide-react';
import ReportDayCorrections from '@/components/attendance/report-day-corrections';
import { Badge } from '@/components/ui/badge';
import { lateLabel } from '@/lib/attendance/late';
import { approvalBadge } from '@/lib/attendance/overtime-approval';
import { reviewText } from '@/lib/attendance/report';
import { isWarning } from '@/lib/attendance/report-person';
import { absenceLabel } from '@/lib/attendance/week-text';
import type { ReportDay } from '@/types';

/**
 * What a day says besides its hours, in one line under it and only when there is something: away or late,
 * what an inspector should notice, where its overtime stands (criterio 2.10) and who reviewed its marks made without a connection; its corrections close it, folded.
 */
export default function ReportDayNotes({ day }: { day: ReportDay }) {
    const reviews = day.reviews ?? [];
    const late = lateLabel(day.lateMinutes);
    const away = absenceLabel(day.absence ?? null);
    const overtime = day.overtimeApproval ?? null;
    const count =
        day.corrections.length +
        day.flags.length +
        reviews.length +
        [late, away, overtime].filter((note) => note !== null).length;

    if (count === 0) {
        return null;
    }

    return (
        <ul className="col-span-full flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-muted-foreground lg:col-start-2">
            {away !== null && (
                <li>
                    <Badge variant="secondary">{away}</Badge>
                </li>
            )}
            {late !== null && (
                <li>
                    <Badge variant="warning">{late}</Badge>
                </li>
            )}
            {day.flags.map((flag) => (
                <li
                    key={flag}
                    className={`flex items-start gap-1.5 ${isWarning(flag) ? 'text-destructive' : ''}`}
                >
                    {isWarning(flag) ? (
                        <TriangleAlert
                            aria-hidden
                            className="mt-0.5 size-4 shrink-0"
                        />
                    ) : (
                        <Clock aria-hidden className="mt-0.5 size-4 shrink-0" />
                    )}
                    {flag}
                </li>
            ))}
            {overtime !== null && (
                <li>
                    <Badge variant={approvalBadge(overtime).variant}>
                        {approvalBadge(overtime).label}
                    </Badge>
                </li>
            )}
            {reviews.map((review) => (
                <li key={reviewText(review)}>{reviewText(review)}</li>
            ))}
            {day.corrections.length > 0 && (
                <li className="basis-full text-foreground">
                    <ReportDayCorrections corrections={day.corrections} />
                </li>
            )}
        </ul>
    );
}
