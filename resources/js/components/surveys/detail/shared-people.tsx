import Initials from '@/components/humetria/initials';
import { Button } from '@/components/ui/button';
import { personRole } from '@/lib/surveys/detail-text';
import type { SurveyPerson } from '@/types';

/** Whoever the survey is shared with, each with what they may do and the button to take them away. */
export default function SharedPeople({
    people,
    onRemove,
}: {
    people: SurveyPerson[];
    onRemove: (person: SurveyPerson) => void;
}) {
    if (people.length === 0) {
        return null;
    }

    return (
        <ul className="flex flex-col gap-3">
            {people.map((person) => (
                <li key={person.id} className="flex items-center gap-3">
                    <Initials name={person.name} className="size-10" />
                    <div className="flex min-w-0 flex-1 flex-col">
                        <span className="font-medium">{person.name}</span>
                        <span className="text-sm text-muted-foreground">
                            {personRole(person)}
                        </span>
                    </div>
                    <Button
                        variant="ghost"
                        size="sm"
                        aria-label={`Quitar a ${person.name}`}
                        onClick={() => onRemove(person)}
                    >
                        Quitar
                    </Button>
                </li>
            ))}
        </ul>
    );
}
