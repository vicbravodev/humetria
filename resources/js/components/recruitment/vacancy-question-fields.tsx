import type { VacancyQuestion } from '@/types';

/** A question of the list as fields of the form, so it goes with the vacancy when it is saved. */
export default function VacancyQuestionFields({
    question,
    index,
}: {
    question: VacancyQuestion;
    index: number;
}) {
    const field = `questions[${index}]`;

    return (
        <>
            <input
                type="hidden"
                name={`${field}[id]`}
                value={question.id ?? ''}
            />
            <input
                type="hidden"
                name={`${field}[text]`}
                value={question.text}
            />
            <input
                type="hidden"
                name={`${field}[type]`}
                value={question.type}
            />
            <input
                type="hidden"
                name={`${field}[knockout]`}
                value={question.knockout ? '1' : '0'}
            />
            {question.options.map((option, at) => (
                <input
                    key={option}
                    type="hidden"
                    name={`${field}[options][${at}]`}
                    value={option}
                />
            ))}
            {question.knockoutAnswer.map((answer, at) => (
                <input
                    key={answer}
                    type="hidden"
                    name={`${field}[knockout_answer][${at}]`}
                    value={answer}
                />
            ))}
        </>
    );
}
