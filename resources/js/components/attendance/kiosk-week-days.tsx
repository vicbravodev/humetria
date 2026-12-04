import { Badge } from '@/components/ui/badge';
import type { WeekDay } from '@/lib/attendance/week';
import { dayRange, dayShort } from '@/lib/attendance/week-fold';
import { duration } from '@/lib/attendance/week-text';

/**
 * The seven days of the week at the tablet, to read: the day, the range of its marks and its hours, and what a day lacks. No
 * way to ask a correction here: the person asks it from their phone or to Recursos Humanos.
 */
export default function KioskWeekDays({ days }: { days: WeekDay[] }) {
    return (
        <section
            aria-labelledby="kiosk-week-days"
            className="flex flex-col gap-2"
        >
            <h2
                id="kiosk-week-days"
                className="text-base font-medium text-muted-foreground"
            >
                Sus marcas
            </h2>
            <ol className="flex flex-col divide-y card px-6">
                {days.map((day) => (
                    <li
                        key={day.date}
                        className="flex min-h-14 flex-wrap items-center gap-x-3 gap-y-1 py-2"
                    >
                        <span className="w-16 shrink-0 font-semibold">
                            {dayShort(day.date)}
                        </span>
                        <span className="flex-1 text-base text-muted-foreground">
                            {dayRange(day)}
                        </span>
                        {day.uncovered && (
                            <Badge variant="warning">Día sin cubrir</Badge>
                        )}
                        {day.missingEnd && (
                            <Badge variant="warning">Sin salida marcada</Badge>
                        )}
                        <span className="font-semibold tabular-nums">
                            {duration(day.workedMinutes)}
                        </span>
                    </li>
                ))}
            </ol>
        </section>
    );
}
