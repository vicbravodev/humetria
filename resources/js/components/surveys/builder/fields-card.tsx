import { Trash2 } from 'lucide-react';
import FieldErrors from '@/components/surveys/builder/field-errors';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import type { ApplicationField } from '@/lib/survey-definition';
import { addField, removeField, updateField } from '@/lib/surveys/builder';
import type { BuilderScope } from '@/types';

const MAX_FIELDS = 5;

/**
 * «Campos de la aplicación»: what is filled in when each application is made (course, instructor…), not answered by
 * the person. Up to five.
 */
export default function FieldsCard({
    fields,
    scope,
}: {
    fields: ApplicationField[];
    scope: BuilderScope;
}) {
    const { apply, errors, readOnly } = scope;

    return (
        <section
            className="flex flex-col gap-4 card p-5 sm:p-6"
            aria-labelledby="campos"
        >
            <div className="flex flex-col gap-1">
                <h2 id="campos" className="text-lg font-semibold">
                    Campos de la aplicación
                </h2>
                <p className="text-sm text-muted-foreground">
                    Se llenan al crear cada aplicación, no los contesta la
                    persona. Sirven para filtrar y sumar resultados («Instructor
                    = Laura Pérez»).
                </p>
            </div>
            {fields.length > 0 && (
                <ul className="flex flex-col gap-3">
                    {fields.map((field, index) => (
                        <li key={field.key} className="flex flex-col gap-1">
                            <div className="flex items-center gap-3">
                                <Input
                                    value={field.label}
                                    disabled={readOnly}
                                    maxLength={300}
                                    aria-label={`Nombre del campo ${index + 1}`}
                                    placeholder="Por ejemplo: Instructor"
                                    className="min-w-0 flex-1"
                                    onChange={(event) =>
                                        apply((d) =>
                                            updateField(
                                                d,
                                                field.key,
                                                event.target.value,
                                            ),
                                        )
                                    }
                                />
                                {!readOnly && (
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        aria-label={`Quitar el campo ${index + 1}`}
                                        onClick={() =>
                                            apply((d) =>
                                                removeField(d, field.key),
                                            )
                                        }
                                    >
                                        <Trash2 aria-hidden />
                                    </Button>
                                )}
                            </div>
                            <FieldErrors
                                id={`${field.key}-errors`}
                                messages={errors[field.key]}
                            />
                        </li>
                    ))}
                </ul>
            )}
            {!readOnly && fields.length < MAX_FIELDS && (
                <div>
                    <Button
                        variant="outline"
                        size="sm"
                        onClick={() => apply(addField)}
                    >
                        Agregar campo
                    </Button>
                </div>
            )}
        </section>
    );
}
