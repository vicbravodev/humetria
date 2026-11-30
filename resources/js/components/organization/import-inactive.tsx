import { UserX } from 'lucide-react';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { countOf } from '@/lib/plural';

/**
 * The people the file finds dados de baja: the import updates their data and they stay out, unless HR marks them here
 * to come back with it, each taking a seat of the plan.
 */
export default function ImportInactive({
    people,
}: {
    people: { row: number; id: string; name: string }[];
}) {
    return (
        <section aria-labelledby="import-inactive" className="grid gap-3">
            <div>
                <h2 id="import-inactive" className="text-card-title">
                    {countOf(people.length, 'persona dada', 'personas dadas')}{' '}
                    de baja
                </h2>
                <p className="text-sm text-muted-foreground">
                    Se actualizan sus datos, pero siguen de baja: no aparecen en
                    las listas, no reciben invitaciones ni pueden marcar. Marca
                    a quien regresa para reactivarlo al importar; cada persona
                    ocupa un asiento de tu plan.
                </p>
            </div>
            <ul className="divide-y divide-border card">
                {people.map(({ row, id, name }) => (
                    <li key={id} className="px-5 py-2 text-sm">
                        <Label className="flex min-h-11 cursor-pointer items-center gap-3 font-normal">
                            <UserX
                                aria-hidden
                                className="size-4 shrink-0 text-muted-foreground"
                            />
                            <span className="mr-auto">
                                <span className="font-medium">Fila {row}:</span>{' '}
                                {name}
                            </span>
                            <span className="text-muted-foreground">
                                Reactivar al importar
                            </span>
                            <Checkbox name="reactivate[]" value={id} />
                        </Label>
                    </li>
                ))}
            </ul>
        </section>
    );
}
