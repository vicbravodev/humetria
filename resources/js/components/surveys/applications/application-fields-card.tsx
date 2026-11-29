import Combobox from '@/components/humetria/combobox';
import InputError from '@/components/humetria/input-error';
import { Label } from '@/components/ui/label';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import type { NewApplicationForm } from '@/hooks/use-new-application';
import { serverSource } from '@/lib/server-options';
import { suggest } from '@/routes/tenant/surveys/fields';
import type { NewApplicationField } from '@/types';

/** «Campos»: the value of each field of the version, chosen from the ones already used in the survey or typed anew. */
export default function ApplicationFieldsCard({
    surveyId,
    fields,
    form,
}: {
    surveyId: string;
    fields: NewApplicationField[];
    form: NewApplicationForm;
}) {
    const tenantSlug = useTenantSlug();

    if (fields.length === 0) {
        return null;
    }

    return (
        <section
            className="flex flex-col gap-4 card p-5 sm:p-6"
            aria-labelledby="campos"
        >
            <div className="flex flex-col gap-1">
                <h2 id="campos" className="text-lg font-semibold">
                    Campos
                </h2>
                <p className="text-sm text-muted-foreground">
                    Escribe para elegir uno que ya usaste o agregar uno nuevo.
                    Con ellos sumas y comparas resultados después.
                </p>
            </div>
            <div className="grid items-start gap-4 lg:grid-cols-2">
                {fields.map((field) => {
                    const id = `field-${field.key}`;
                    const error = form.errors[`field_values.${field.key}`];
                    const value = form.state.values[field.key];

                    return (
                        <div key={field.key} className="flex flex-col gap-2">
                            <Label htmlFor={id}>
                                {field.required
                                    ? field.label
                                    : `${field.label} (opcional)`}
                            </Label>
                            <Combobox
                                id={id}
                                name={id}
                                source={serverSource(
                                    suggest.url([
                                        tenantSlug,
                                        surveyId,
                                        field.key,
                                    ]),
                                    [],
                                    { allowNew: true, byName: true },
                                )}
                                defaultValue={
                                    value === undefined || value === ''
                                        ? undefined
                                        : { value, label: value }
                                }
                                placeholder="Elige o escribe un valor"
                                invalid={error !== undefined}
                                onChange={(option) =>
                                    form.value(field.key, option.label)
                                }
                            />
                            <InputError message={error} />
                        </div>
                    );
                })}
            </div>
        </section>
    );
}
