import { Badge } from '@/components/ui/badge';
import { lateLabel } from '@/lib/attendance/late';
import type { WeekDay as Day } from '@/lib/attendance/week';

/** What asks to be looked at in a day: a correction that waits, a lateness, no end marked, a day not covered. */
export default function WeekDayFlags({
    day,
    waits,
}: {
    day: Day;
    waits: boolean;
}) {
    const flags = [
        waits ? 'Corrección pendiente' : null,
        lateLabel(day.lateMinutes),
        day.missingEnd ? 'Sin salida marcada' : null,
        day.uncovered ? 'Día sin cubrir' : null,
    ].filter((flag) => flag !== null);

    return (
        <div className="flex flex-wrap gap-2 pb-1 pl-6 empty:hidden">
            {flags.map((flag) => (
                <Badge key={flag} variant="warning">
                    {flag}
                </Badge>
            ))}
        </div>
    );
}
