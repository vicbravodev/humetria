import OptionRows from '@/components/humetria/option-rows';
import { Input } from '@/components/ui/input';
import { OTHER } from '@/lib/survey-answers';
import type { Answer } from '@/lib/survey-answers';
import type { ChoiceQuestion } from '@/lib/survey-definition';

function chosen(answer: Answer | undefined): string | string[] | null {
    if (typeof answer === 'string') {
        return answer;
    }

    return Array.isArray(answer)
        ? answer.filter((item): item is string => typeof item === 'string')
        : null;
}

/**
 * One or several options as full-width rows, «Otra» last when the question takes it, with its box under the rows while it
 * is chosen. Choosing only marks it.
 */
export default function ChoiceAnswer({
    question,
    answer,
    other,
    onAnswer,
    onOther,
    describedBy,
}: {
    question: ChoiceQuestion;
    answer: Answer | undefined;
    other: string;
    onAnswer: (value: Answer) => void;
    onOther: (text: string) => void;
    describedBy: string | undefined;
}) {
    const value = chosen(answer);
    const options = question.options.map((option) => ({
        value: option,
        label: option,
    }));
    const otherChosen =
        value === OTHER || (Array.isArray(value) && value.includes(OTHER));

    return (
        <div className="flex flex-col gap-3">
            <OptionRows
                name={question.key}
                legend={question.title}
                shown={false}
                multiple={question.type === 'multiple_choice'}
                columns={1}
                options={
                    question.allowOther
                        ? [...options, { value: OTHER, label: 'Otra' }]
                        : options
                }
                value={value}
                onChange={onAnswer}
                describedBy={describedBy}
            />
            {otherChosen && (
                <Input
                    aria-label="Su respuesta en «Otra»"
                    autoComplete="off"
                    maxLength={200}
                    value={other}
                    onChange={(event) => onOther(event.target.value)}
                    className="h-12 text-base"
                />
            )}
        </div>
    );
}
