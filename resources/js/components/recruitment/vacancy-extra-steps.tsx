import { Plus, X } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import type { VacancyExtraStep } from '@/types';

type Errors = Partial<Record<string, string>>;

/** The steps this vacancy adds to the process (a practical exam, a medical check), each with how long it takes. */
export default function VacancyExtraSteps({
    initial,
    errors,
}: {
    initial: VacancyExtraStep[];
    errors: Errors;
}) {
    const [steps, setSteps] = useState(() =>
        initial.map((step, key) => ({ ...step, key })),
    );
    const nextKey = () => Math.max(-1, ...steps.map((step) => step.key)) + 1;

    return (
        <fieldset className="flex flex-col gap-2">
            <legend className="mb-1 text-sm font-medium">
                Pasos propios del proceso
            </legend>
            <p className="mb-1 text-sm text-muted-foreground">
                Lo que esta vacante suma a las etapas: un examen práctico, una
                visita a la planta.
            </p>
            {steps.length > 0 && (
                <ul className="flex flex-col gap-2">
                    {steps.map((step, index) => (
                        <li
                            key={step.key}
                            className="grid grid-cols-[minmax(0,2fr)_minmax(0,1fr)_auto] items-start gap-2"
                        >
                            <div className="flex flex-col gap-1">
                                <Input
                                    name={`extra_steps[${index}][title]`}
                                    aria-label={`Paso ${index + 1}`}
                                    maxLength={80}
                                    placeholder="Examen práctico"
                                    defaultValue={step.title}
                                    aria-invalid={
                                        errors[`extra_steps.${index}.title`] !==
                                            undefined || undefined
                                    }
                                />
                                {errors[`extra_steps.${index}.title`] !==
                                    undefined && (
                                    <p
                                        role="alert"
                                        className="text-sm text-destructive"
                                    >
                                        {errors[`extra_steps.${index}.title`]}
                                    </p>
                                )}
                            </div>
                            <Input
                                name={`extra_steps[${index}][time]`}
                                aria-label={`Plazo del paso ${index + 1}`}
                                maxLength={40}
                                placeholder="1 hora"
                                defaultValue={step.time}
                            />
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                className="size-11"
                                aria-label={`Quitar el paso ${index + 1}`}
                                onClick={() =>
                                    setSteps(
                                        steps.filter(
                                            (other) => other.key !== step.key,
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
            {steps.length < 6 && (
                <Button
                    type="button"
                    variant="outline"
                    className="self-start"
                    onClick={() =>
                        setSteps([
                            ...steps,
                            { key: nextKey(), title: '', time: '' },
                        ])
                    }
                >
                    <Plus aria-hidden />
                    Agregar paso
                </Button>
            )}
        </fieldset>
    );
}
