import InputError from '@/components/humetria/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { ExpensePolicyCategory, ExpensePolicyRow } from '@/types';

/** The most per line of each category in use, in pesos; an empty one is no cap. */
export default function PolicyCapsFields({
    policy,
    categories,
    errors,
}: {
    policy: ExpensePolicyRow | null;
    categories: ExpensePolicyCategory[];
    errors: Partial<Record<string, string>>;
}) {
    return (
        <fieldset className="grid gap-3">
            <legend className="mb-1 text-sm font-medium">
                Tope por partida (pesos)
            </legend>
            {categories.length === 0 ? (
                <p className="text-caption text-muted-foreground">
                    Aún no hay categorías en uso: agrégalas en Catálogos para
                    ponerles tope.
                </p>
            ) : (
                categories.map((category) => {
                    const id = `policy-cap-${category.id}`;
                    const error = errors[`caps.${category.id}`];

                    return (
                        <div key={category.id} className="grid gap-1.5">
                            <Label htmlFor={id} className="font-normal">
                                {category.name}
                            </Label>
                            <Input
                                id={id}
                                name={`caps[${category.id}]`}
                                inputMode="decimal"
                                placeholder="Sin tope"
                                defaultValue={policy?.caps[category.id] ?? ''}
                                aria-invalid={error !== undefined || undefined}
                            />
                            <InputError message={error} />
                        </div>
                    );
                })
            )}
            <InputError message={errors['caps']} />
        </fieldset>
    );
}
