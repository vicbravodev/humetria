import { ChevronRight, Pencil } from 'lucide-react';
import WeekDayFlags from '@/components/attendance/week-day-flags';
import WeekDayOvertime from '@/components/attendance/week-day-overtime';
import WeekMark from '@/components/attendance/week-mark';
import type { WeekDay as Day } from '@/lib/attendance/week';
import { dayNeedsLook, dayRange, dayShort } from '@/lib/attendance/week-fold';
import { duration } from '@/lib/attendance/week-text';

/**
 * One day of the week, folded (board «Asistencia: su semana»): its name, the range of its marks and its hours; open, its
 * marks on a line of time, its flags, its overtime's authorization, and «Corregir este día», which asks for all of the day at once. It opens
 * by itself only when something in it asks to be looked at.
 */
export default function WeekDay({
    day,
    waits,
    onAsk,
}: {
    day: Day;
    /** A correction of the day waits for RH. */
    waits: boolean;
    /** Opens the correction of this day. */
    onAsk: () => void;
}) {
    const range = dayRange(day);
    // «09:14 a 18:00» stays on one line; what follows it («del día siguiente») may wrap.
    const times = /^\d{2}:\d{2} a \d{2}:\d{2}/.exec(range)?.[0] ?? '';

    return (
        <li className="border-t first:border-t-0">
            <details className="group" open={waits || dayNeedsLook(day)}>
                <summary className="flex min-h-14 cursor-pointer list-none items-center gap-2.5 rounded-md focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring [&::-webkit-details-marker]:hidden">
                    <span className="w-16 shrink-0 font-semibold whitespace-nowrap">
                        {dayShort(day.date)}
                    </span>
                    <span className="flex-1 text-base text-muted-foreground">
                        <span className="whitespace-nowrap">{times}</span>
                        {range.slice(times.length)}
                    </span>
                    <span className="font-semibold whitespace-nowrap tabular-nums">
                        {duration(day.workedMinutes)}
                    </span>
                    <ChevronRight
                        aria-hidden
                        className="size-5 shrink-0 text-muted-foreground transition-transform duration-base ease-out group-open:rotate-90 motion-reduce:transition-none"
                    />
                </summary>
                <div className="flex flex-col gap-0.5 pt-1 pb-3.5 pl-1">
                    <WeekDayFlags day={day} waits={waits} />
                    <WeekDayOvertime approval={day.overtimeApproval ?? null} />
                    {day.marks.length > 0 && (
                        <ul className="flex flex-col">
                            {day.marks.map((mark) => (
                                <WeekMark key={mark.id} mark={mark} />
                            ))}
                        </ul>
                    )}
                    <button
                        type="button"
                        className="mt-1.5 ml-6 inline-flex min-h-11 items-center gap-2 self-start rounded-lg border border-input bg-card px-3.5 text-base font-medium focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                        onClick={onAsk}
                    >
                        <Pencil aria-hidden className="size-5 text-primary" />
                        Corregir este día
                    </button>
                </div>
            </details>
        </li>
    );
}
