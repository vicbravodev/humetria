import { X } from 'lucide-react';
import Combobox from '@/components/humetria/combobox';
import InputError from '@/components/humetria/input-error';
import VacancyField from '@/components/recruitment/vacancy-field';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import type { Option } from '@/lib/option-search';
import type { KitQuestion } from '@/types';

/**
 * One question of a kit as fields of the sheet: the criterion of the profile it scores, what is asked, and what each of
 * the four levels of the scale means.
 */
export default function InterviewKitQuestion({
    index,
    question,
    criteria,
    errors,
    onRemove,
}: {
    index: number;
    question: KitQuestion;
    criteria: Option[];
    errors: Partial<Record<string, string>>;
    onRemove: () => void;
}) {
    const field = `questions[${index}]`;
    const id = `kit-question-${index}`;

    return (
        <fieldset className="grid gap-4 rounded-[10px] border p-4">
            <legend className="sr-only">Pregunta {index + 1}</legend>
            {question.id !== null && (
                <input
                    type="hidden"
                    name={`${field}[id]`}
                    value={question.id}
                />
            )}
            <div className="flex items-center justify-between gap-3">
                <p className="text-xs font-medium tracking-wide text-muted-foreground uppercase">
                    Pregunta {index + 1}
                </p>
                <Button
                    type="button"
                    variant="ghost"
                    size="icon"
                    className="size-11"
                    aria-label={`Quitar la pregunta ${index + 1}`}
                    onClick={onRemove}
                >
                    <X aria-hidden />
                </Button>
            </div>
            <VacancyField
                id={`${id}-criterion`}
                label="Criterio que evalúa"
                error={errors[`questions.${index}.job_criterion_id`]}
            >
                <Combobox
                    id={`${id}-criterion`}
                    name={`${field}[job_criterion_id]`}
                    source={{ options: criteria }}
                    defaultValue={criteria.find(
                        (criterion) => criterion.value === question.criterionId,
                    )}
                    placeholder="Elige un criterio del perfil"
                />
            </VacancyField>
            <VacancyField
                id={`${id}-text`}
                label="Pregunta"
                error={errors[`questions.${index}.text`]}
            >
                <Textarea
                    id={`${id}-text`}
                    name={`${field}[text]`}
                    rows={2}
                    defaultValue={question.text}
                />
            </VacancyField>
            <div className="grid gap-2">
                <p className="text-sm font-medium">Qué significa cada nivel</p>
                {question.anchors.map((anchor, level) => (
                    <div key={level} className="grid gap-1">
                        <div className="flex items-center gap-3">
                            <span
                                aria-hidden
                                className="w-4 text-right font-semibold tabular-nums"
                            >
                                {level + 1}
                            </span>
                            <Input
                                aria-label={`Nivel ${level + 1} de la pregunta ${index + 1}`}
                                name={`${field}[anchors][${level}]`}
                                defaultValue={anchor}
                            />
                        </div>
                        <InputError
                            message={
                                errors[`questions.${index}.anchors.${level}`]
                            }
                        />
                    </div>
                ))}
                <InputError message={errors[`questions.${index}.anchors`]} />
            </div>
        </fieldset>
    );
}
