import OptionRows from '@/components/humetria/option-rows';
import type { FlowOption } from '@/lib/question-flow';
import type { Question } from '@/lib/survey-definition';

const SCALE = ['1', '2', '3', '4', '5'];

/** The options a question shows the person, when its type is chosen from options; null otherwise. */
function choices(question: Question): FlowOption[] | null {
    switch (question.type) {
        case 'single_choice':
        case 'multiple_choice':
            return question.options.map((option) => ({
                value: option,
                label: option,
            }));
        case 'yes_no':
            return [
                { value: 'yes', label: 'Sí' },
                { value: 'no', label: 'No' },
            ];
        case 'scale': {
            const [low, high] = question.scaleLabels;

            return SCALE.map((point) => ({
                value: point,
                label:
                    point === '1'
                        ? `1 · ${low}`
                        : point === '5'
                          ? `5 · ${high}`
                          : point,
            }));
        }
        default:
            return null;
    }
}

/** What the rest of the types look like to the person, without answering them here. */
function placeholder(question: Question): string {
    if (question.type === 'matrix') {
        return question.rows.join(' · ');
    }

    return question.type === 'recommend' ? 'De 0 a 10' : 'Su respuesta';
}

/**
 * One question as the person sees it on the phone, in «usted». The ones of options answer here, so a rule of the
 * section after can be tried.
 */
export default function PreviewQuestion({
    question,
    value,
    onChange,
}: {
    question: Question;
    value: string | string[] | null;
    onChange: (value: string | string[]) => void;
}) {
    if (question.type === 'info') {
        return <p className="text-muted-foreground">{question.title}</p>;
    }
    const options = choices(question);
    const title = question.title === '' ? 'Pregunta sin texto' : question.title;

    return (
        <div className="flex flex-col gap-3">
            {options === null ? (
                <>
                    <p className="font-medium">{title}</p>
                    <div
                        aria-hidden
                        className="flex min-h-11 items-center rounded-md border px-3 text-sm text-muted-foreground"
                    >
                        {placeholder(question)}
                    </div>
                </>
            ) : (
                <OptionRows
                    name={`preview-${question.key}`}
                    legend={
                        question.required ? `${title} (obligatoria)` : title
                    }
                    shown
                    options={options}
                    multiple={question.type === 'multiple_choice'}
                    columns={1}
                    value={value}
                    onChange={onChange}
                />
            )}
        </div>
    );
}
