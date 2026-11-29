import { useState } from 'react';
import Combobox from '@/components/humetria/combobox';
import InputError from '@/components/humetria/input-error';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import type { Option } from '@/lib/option-search';
import { serverSource } from '@/lib/server-options';
import { addChoice, removeChoice } from '@/lib/telework/choices';
import { employees } from '@/routes/tenant/telework/teleworkers';
import ChosenChip from '@/components/humetria/chosen-chip';

/**
 * Who attended: the active people of the chosen center, searched on the server and added one by one. Without a
 * center there is nobody to search; changing the center starts the list again (the parent keys this by center).
 */
export default function TrainingAttendeesField({
    centerId,
    error,
}: {
    centerId: string;
    error: string | undefined;
}) {
    const tenantSlug = useTenantSlug();
    const [chosen, setChosen] = useState<Option[]>([]);

    return (
        <div className="grid gap-2">
            <label htmlFor="training-attendee" className="font-medium">
                Asistentes
            </label>
            {centerId === '' ? (
                <p className="text-meta text-muted-foreground">
                    Elige primero el centro de trabajo.
                </p>
            ) : (
                <Combobox
                    id="training-attendee"
                    name="attendee_search"
                    source={serverSource(
                        employees.url({
                            tenant: tenantSlug,
                            workCenter: centerId,
                        }),
                    )}
                    placeholder="Busca y agrega a una persona"
                    invalid={error !== undefined}
                    onChange={(person) =>
                        setChosen((current) => addChoice(current, person))
                    }
                />
            )}
            <ul
                aria-label="Asistentes elegidos"
                className="flex flex-wrap gap-2"
            >
                {chosen.map((person) => (
                    <ChosenChip
                        key={person.value}
                        label={person.label}
                        removeLabel={`Quitar a ${person.label}`}
                        onRemove={() =>
                            setChosen((current) =>
                                removeChoice(current, person.value),
                            )
                        }
                    >
                        <input
                            type="hidden"
                            name="employee_ids[]"
                            value={person.value}
                        />
                    </ChosenChip>
                ))}
            </ul>
            <InputError message={error} />
        </div>
    );
}
