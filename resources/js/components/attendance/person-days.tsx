import { useState } from 'react';
import DayTrackAxis from '@/components/attendance/day-track-axis';
import PersonDayRow from '@/components/attendance/person-day-row';
import PersonRestRow from '@/components/attendance/person-rest-row';
import { trackWindow } from '@/lib/attendance/day-track';
import { PERSON_DAY_GRID, dayRows, personTrack } from '@/lib/attendance/person';
import { cn } from '@/lib/utils';
import type { AttendancePersonProps, PersonDay } from '@/types';

/**
 * The table of the week's days first (board Persona): every day on one axis of hours, a day opened under its row, one at
 * a time, and the rest days without marks in a single row at the end.
 */
export default function PersonDays({
    days,
    person,
}: {
    days: PersonDay[];
    person: AttendancePersonProps['person'] & { canManage: boolean };
}) {
    const [open, setOpen] = useState<string | null>(null);
    const window = trackWindow(
        days.filter((day) => day.marks.length > 0).map(personTrack),
    );

    return (
        <div className="overflow-hidden card">
            <div
                aria-hidden
                className={cn(
                    'hidden items-end gap-x-6 bg-muted px-5 py-2 text-caption text-muted-foreground lg:grid',
                    PERSON_DAY_GRID,
                )}
            >
                <span className="pl-6">Día</span>
                <span>Entrada – salida</span>
                <div className="@container hidden lg:block">
                    <div className="hidden xl:block">
                        <DayTrackAxis window={window} />
                    </div>
                </div>
                <span className="text-right">Horas</span>
                <span className="hidden xl:block">Evidencia</span>
            </div>
            {dayRows(days).map((row) =>
                row.kind === 'rest' ? (
                    <PersonRestRow key="rest" days={row.days} />
                ) : (
                    <PersonDayRow
                        key={row.day.date}
                        day={row.day}
                        window={window}
                        open={open === row.day.date}
                        onToggle={() =>
                            setOpen(open === row.day.date ? null : row.day.date)
                        }
                        person={person}
                    />
                ),
            )}
        </div>
    );
}
