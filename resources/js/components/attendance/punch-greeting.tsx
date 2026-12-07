import DayStatusCard from '@/components/attendance/day-status-card';
import NotYou from '@/components/attendance/not-you';
import PersonHeading from '@/components/humetria/person-heading';
import type { DayMark, PunchToday, Signer } from '@/lib/attendance/punch';
import { dayStatus, firstName, greeting } from '@/lib/attendance/punch-view';
import { dayTitle } from '@/lib/attendance/week-text';

/**
 * The top of Marcar: who the screen speaks to, with «¿No es usted?» and where their day stands, or how to mark for a phone that
 * knows nobody. `today` is the center's date and time now.
 */
export default function PunchGreeting({
    person,
    marks,
    day,
    today,
    onForget,
}: {
    person: Signer | null;
    marks: DayMark[] | null;
    /** The page's day of the person: a start now that would be a return is a day ended (the server's). */
    day: PunchToday | null;
    today: { date: string; time: string };
    onForget: () => void;
}) {
    if (person === null) {
        return (
            <PersonHeading title="Marcar su jornada">
                Marque con su huella, su rostro o su PIN.
            </PersonHeading>
        );
    }

    return (
        <>
            <PersonHeading
                title={`${greeting(Number(today.time.slice(0, 2)))}, ${firstName(person.name)}`}
            >
                {dayTitle(today.date)}
            </PersonHeading>
            <NotYou onForget={onForget} />
            <DayStatusCard
                status={dayStatus(person.next, marks, day?.returning)}
            />
        </>
    );
}
