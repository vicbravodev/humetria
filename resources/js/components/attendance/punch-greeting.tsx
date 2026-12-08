import NotYou from '@/components/attendance/not-you';
import PersonHeading from '@/components/humetria/person-heading';
import type { Signer } from '@/lib/attendance/punch';
import { firstName, greeting } from '@/lib/attendance/punch-view';
import { dayTitle } from '@/lib/attendance/week-text';

/**
 * The top of Marcar (boards 1 and 2): who the screen speaks to, the date and their center, and «No soy Ana». `today` is the
 * center's date and time now.
 */
export default function PunchGreeting({
    person,
    center,
    today,
    onForget,
}: {
    person: Signer;
    /** The person's center; null when the page names none. */
    center: string | null;
    today: { date: string; time: string };
    onForget: () => void;
}) {
    const date = dayTitle(today.date);

    return (
        <div className="flex flex-col gap-1">
            <PersonHeading
                title={`${greeting(Number(today.time.slice(0, 2)))}, ${firstName(person.name)}`}
            >
                {center === null ? date : `${date} · ${center}`}
            </PersonHeading>
            <NotYou name={person.name} onForget={onForget} />
        </div>
    );
}
