import type { ReactNode } from 'react';
import Initials from '@/components/humetria/initials';
import { personRole } from '@/lib/surveys/detail-text';
import type { SurveyPerson } from '@/types';

/** «Quién la ve»: who made the survey and whoever it is shared with, besides those who see every survey. */
export default function PeopleCard({
    people,
    action,
}: {
    people: SurveyPerson[];
    action: ReactNode;
}) {
    return (
        <section
            className="flex flex-col gap-4 card p-5"
            aria-labelledby="compartida"
        >
            <div className="flex items-center justify-between gap-3">
                <h2 id="compartida" className="text-lg font-semibold">
                    Quién la ve
                </h2>
                {action}
            </div>
            {people.length > 0 && (
                <ul className="flex flex-col gap-3">
                    {people.map((person) => (
                        <li key={person.id} className="flex items-center gap-3">
                            <Initials name={person.name} className="size-10" />
                            <div className="flex min-w-0 flex-col">
                                <span className="font-medium">
                                    {person.name}
                                </span>
                                <span className="text-sm text-muted-foreground">
                                    {personRole(person)}
                                </span>
                            </div>
                        </li>
                    ))}
                </ul>
            )}
            <p className="text-sm text-muted-foreground">
                También la ve quien tiene el permiso de ver todas las encuestas.
                La dueña o el dueño de la empresa siempre la ve.
            </p>
        </section>
    );
}
