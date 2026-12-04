import { dayNote, dayRange } from '@/lib/attendance/person';
import { duration } from '@/lib/attendance/week-text';
import { cn } from '@/lib/utils';
import type { PersonDay } from '@/types';

const hoursOf = (day: PersonDay) => ({
    text: day.workedMinutes > 0 ? duration(day.workedMinutes) : '—',
    under:
        day.overtimeMinutes > 0
            ? `+${duration(day.overtimeMinutes)} extra`
            : '',
});

/** A day's start and end with what it misses under them, or its hours with the overtime under them. */
export default function PersonDayFigures({
    day,
    part,
    className,
}: {
    day: PersonDay;
    part: 'range' | 'hours';
    className?: string;
}) {
    const note = dayNote(day);
    const hours = part === 'hours';
    const shown = hours
        ? hoursOf(day)
        : { text: dayRange(day), under: note.text };

    return (
        <div
            className={cn(
                'flex flex-col tabular-nums',
                hours && 'items-end text-right',
                className,
            )}
        >
            <span className={cn(hours && 'font-semibold')}>{shown.text}</span>
            <span
                className={cn(
                    'text-caption',
                    !hours && note.warn
                        ? 'text-warning-foreground'
                        : 'text-muted-foreground',
                )}
            >
                {shown.under}
            </span>
        </div>
    );
}
