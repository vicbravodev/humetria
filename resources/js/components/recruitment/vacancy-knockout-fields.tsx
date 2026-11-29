import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import type { QuestionDraft } from '@/lib/recruitment/question-draft';

/** Whether the question is a knockout and, if so, which of its answers pass. */
export default function VacancyKnockoutFields({
    draft,
    answers,
    onChange,
}: {
    draft: QuestionDraft;
    answers: { value: string; label: string }[];
    onChange: (patch: Partial<QuestionDraft>) => void;
}) {
    const toggle = (answer: string, on: boolean) =>
        onChange({
            knockoutAnswer: on
                ? [...draft.knockoutAnswer, answer]
                : draft.knockoutAnswer.filter((other) => other !== answer),
        });

    return (
        <div className="grid gap-3">
            <div className="flex items-center gap-3">
                <Checkbox
                    id="question-knockout"
                    checked={draft.knockout}
                    onCheckedChange={(checked) =>
                        onChange({ knockout: checked === true })
                    }
                />
                <Label htmlFor="question-knockout">Es eliminatoria</Label>
            </div>
            {draft.knockout && (
                <fieldset className="grid gap-2">
                    <legend className="mb-1 text-sm font-medium">
                        Respuestas que pasan
                    </legend>
                    {answers.map((answer) => (
                        <div
                            key={answer.value}
                            className="flex items-center gap-3"
                        >
                            <Checkbox
                                id={`pass-${answer.value}`}
                                checked={draft.knockoutAnswer.includes(
                                    answer.value,
                                )}
                                onCheckedChange={(checked) =>
                                    toggle(answer.value, checked === true)
                                }
                            />
                            <Label htmlFor={`pass-${answer.value}`}>
                                {answer.label}
                            </Label>
                        </div>
                    ))}
                </fieldset>
            )}
        </div>
    );
}
