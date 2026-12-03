import { Badge } from '@/components/ui/badge';
import { DAY_GRID, shortDay } from '@/lib/attendance/report-week';
import { absenceLabel } from '@/lib/attendance/week-text';
import { cn } from '@/lib/utils';
import type { ReportDay } from '@/types';

/** A day that only says the person was away (criterio 6.1): its day and «Vacaciones» or «Permiso», no empty columns. */
export default function ReportDayAway({ day }: { day: ReportDay }) {
    return (
        <div
            data-slot="report-day"
            className={cn(
                'grid grid-cols-2 items-center gap-x-4 gap-y-2 border-t px-4 py-3.5 md:gap-x-6 md:px-5',
                DAY_GRID,
            )}
        >
            <div className="col-span-2 flex flex-col md:col-span-1">
                <span className="font-medium">{shortDay(day.date)}</span>
            </div>
            <span className="col-span-2 md:col-[2/-1]">
                <Badge variant="secondary">
                    {absenceLabel(day.absence ?? null)}
                </Badge>
            </span>
        </div>
    );
}
