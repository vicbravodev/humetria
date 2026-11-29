import InputError from '@/components/humetria/input-error';
import Notice from '@/components/humetria/notice';
import AnswerInput from '@/components/surveys/respond/answer-input';
import type { SurveyResponse } from '@/hooks/use-survey-response';
import type { Question } from '@/lib/survey-definition';

/** One question of a section: its number, whether it must be answered, the question, its field and what is missing. */
export default function RespondQuestion({
    question,
    number,
    response,
}: {
    question: Question;
    number: number;
    response: SurveyResponse;
}) {
    const error = response.errorOf(question.key);
    const errorId = `answer-${question.key}-error`;

    if (question.type === 'info') {
        return (
            <Notice tone="info" size="portal">
                <p>{question.title}</p>
            </Notice>
        );
    }

    return (
        <div className="flex flex-col gap-4">
            <div>
                <p className="mb-1.5 text-sm font-semibold text-primary">
                    Pregunta {number}
                    {question.required && ' · Obligatoria'}
                </p>
                <h2 className="text-question text-balance">{question.title}</h2>
            </div>
            <AnswerInput
                question={question}
                response={response}
                describedBy={error === undefined ? undefined : errorId}
            />
            <InputError id={errorId} message={error} />
        </div>
    );
}
