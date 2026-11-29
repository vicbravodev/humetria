import { X } from 'lucide-react';
import { useState } from 'react';
import Combobox from '@/components/humetria/combobox';
import Initials from '@/components/humetria/initials';
import InputError from '@/components/humetria/input-error';
import VacancyField from '@/components/recruitment/vacancy-field';
import { Button } from '@/components/ui/button';
import type { VacancyPerson } from '@/types';

/** Who interviews for the vacancy, each one a field of the form; more are added from those not on it yet. */
export default function VacancyInterviewers({
    initial,
    people,
    error,
}: {
    initial: string[];
    people: VacancyPerson[];
    error?: string | undefined;
}) {
    const [chosen, setChosen] = useState(initial);
    const [adding, setAdding] = useState(0);
    const team = chosen.map(
        (key) =>
            people.find((person) => person.value === key) ?? {
                value: key,
                label: key,
            },
    );
    const left = people.filter((person) => !chosen.includes(person.value));

    return (
        <>
            {team.length > 0 && (
                <ul
                    aria-label="Entrevistadores"
                    className="flex flex-col gap-3"
                >
                    {team.map((person, index) => (
                        <li
                            key={person.value}
                            className="flex items-center gap-3"
                        >
                            <input
                                type="hidden"
                                name={`interviewers[${index}]`}
                                value={person.value}
                            />
                            <Initials name={person.label} />
                            <span className="flex min-w-0 flex-1 flex-col">
                                <span className="font-medium">
                                    {person.label}
                                </span>
                                <span className="text-sm text-muted-foreground">
                                    Entrevistador · {person.hint ?? 'Panel'}
                                </span>
                            </span>
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                className="size-11"
                                aria-label={`Quitar a ${person.label}`}
                                onClick={() =>
                                    setChosen(
                                        chosen.filter(
                                            (key) => key !== person.value,
                                        ),
                                    )
                                }
                            >
                                <X aria-hidden />
                            </Button>
                        </li>
                    ))}
                </ul>
            )}
            <InputError message={error} />
            {left.length > 0 && (
                <div className="max-w-[480px]">
                    <VacancyField
                        id={`add-interviewer-${adding}`}
                        label="Agregar entrevistador"
                    >
                        <Combobox
                            key={adding}
                            id={`add-interviewer-${adding}`}
                            name=""
                            source={{ options: left }}
                            placeholder="Busca a quien entrevista"
                            onChange={(option) => {
                                setChosen([...chosen, option.value]);
                                setAdding(adding + 1);
                            }}
                        />
                    </VacancyField>
                </div>
            )}
        </>
    );
}
