import { Trash2 } from 'lucide-react';
import FieldErrors from '@/components/surveys/builder/field-errors';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import type { ApplicationField } from '@/lib/survey-definition';
import { removeField, requireField, updateField } from '@/lib/surveys/builder';
import type { BuilderScope } from '@/types';

/** One field of the applications: its name, «Obligatorio» and, while editing, «Quitar». */
export default function FieldRow({
    field,
    index,
    scope,
}: {
    field: ApplicationField;
    index: number;
    scope: BuilderScope;
}) {
    const { apply, errors, readOnly } = scope;

    return (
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
                            updateField(d, field.key, event.target.value),
                        )
                    }
                />
                <div className="flex items-center gap-2">
                    <Checkbox
                        id={`${field.key}-required`}
                        checked={field.required}
                        disabled={readOnly}
                        onCheckedChange={(checked) =>
                            apply((d) =>
                                requireField(d, field.key, checked === true),
                            )
                        }
                    />
                    <Label htmlFor={`${field.key}-required`}>Obligatorio</Label>
                </div>
                {!readOnly && (
                    <Button
                        variant="ghost"
                        size="icon"
                        aria-label={`Quitar el campo ${index + 1}`}
                        onClick={() => apply((d) => removeField(d, field.key))}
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
    );
}
