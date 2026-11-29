import FieldRow from '@/components/surveys/builder/field-row';
import { Button } from '@/components/ui/button';
import type { ApplicationField } from '@/lib/survey-definition';
import { addField } from '@/lib/surveys/builder';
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
    const { apply, readOnly } = scope;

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
                        <FieldRow
                            key={field.key}
                            field={field}
                            index={index}
                            scope={scope}
                        />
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
