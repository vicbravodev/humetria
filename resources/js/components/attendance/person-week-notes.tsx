import { TriangleAlert } from 'lucide-react';
import DisputeNote from '@/components/attendance/dispute-note';
import ScheduleNote from '@/components/attendance/schedule-note';
import { Badge } from '@/components/ui/badge';
import InternalCapBadge from '@/components/attendance/internal-cap-badge';
import { absentNote, quietWeek, weekNotes } from '@/lib/attendance/overview';
import type { OverviewPerson } from '@/types';

/**
 * What warns RH of a person's week: no agreed schedule (with the way to fix it), the limits broken or the week near the
 * cap, the internal cap of their base center passed (it only tells), the days away with approved vacations or a leave, which are not days without marks, and what the person disputed.
 */
export default function PersonWeekNotes({
    person,
    scheduleHref,
}: {
    person: OverviewPerson;
    scheduleHref: string;
}) {
    const notes = weekNotes(person);
    const away = absentNote(person.absentDays);

    return (
        <div className="flex flex-wrap gap-1.5">
            <ScheduleNote person={person} href={scheduleHref} />
            {/* A notice is a sentence, not a state: it wraps as a line with its sign (ReportDayNotes), never a pill that widens the table. */}
            {notes.length > 0 && (
                <ul
                    className={`flex basis-full flex-col gap-1 text-sm ${person.flags.length > 0 ? 'text-destructive' : 'text-warning-foreground'}`}
                >
                    {notes.map((note) => (
                        <li key={note} className="flex items-start gap-1.5">
                            <TriangleAlert
                                aria-hidden
                                className="mt-0.5 size-4 shrink-0"
                            />
                            {note}
                        </li>
                    ))}
                </ul>
            )}
            <InternalCapBadge hours={person.overInternalCap} />
            {away !== null && (
                <Badge
                    variant="secondary"
                    title="Vacaciones o permiso aprobado: no son días sin marcas."
                >
                    {away}
                </Badge>
            )}
            {person.dispute !== null && (
                <DisputeNote dispute={person.dispute} />
            )}
            {quietWeek(person) && (
                <span className="text-muted-foreground">Sin avisos</span>
            )}
        </div>
    );
}
