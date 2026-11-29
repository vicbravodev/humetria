import { Info } from 'lucide-react';
import InputError from '@/components/humetria/input-error';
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
            <div className="flex items-start gap-3 rounded-xl bg-muted px-4 py-3.5 text-base leading-6">
                <Info
                    aria-hidden="true"
                    className="mt-0.5 size-5 shrink-0 text-primary"
                />
                <p>{question.title}</p>
            </div>
        );
    }

    return (
        <div className="flex flex-col gap-4">
            <div>
                <p className="mb-1.5 text-sm font-semibold text-primary">
                    Pregunta {number}
                    {question.required && ' · Obligatoria'}
                </p>
                <h2 className="text-xl leading-7 font-semibold tracking-[-0.01em] text-balance md:text-2xl md:leading-8">
                    {question.title}
                </h2>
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
