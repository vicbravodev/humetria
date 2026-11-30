import Notice from '@/components/humetria/notice';
import AnswerInput from '@/components/surveys/respond/answer-input';
import type { Answering } from '@/components/surveys/respond/answer-input';
import type { Question } from '@/lib/survey-definition';
import { previewQuestion } from '@/lib/survey-preview';

/**
 * One question as the person sees it on the phone (RespondQuestion): its number, whether it must be answered, and the very
 * field the survey answers it with, drawn as on a phone. It answers here, so a rule of a later section can be tried; the
 * answers stay in the preview and go nowhere.
 */
export default function PreviewQuestion({
    question,
    number,
    response,
}: {
    question: Question;
    number: number;
    response: Answering;
}) {
    if (question.type === 'info') {
        return (
            <Notice tone="info" size="portal">
                <p>{question.title}</p>
            </Notice>
        );
    }
    const shown = previewQuestion(question);
    const answer = response.answers[question.key];
    // The answers of the preview keep the key of the question (its rules read them); only the fields take the new one.
    const answering: Answering = {
        answers: answer === undefined ? {} : { [shown.key]: answer },
        others: { [shown.key]: response.others[question.key] ?? '' },
        answer: (_key, value) => response.answer(question.key, value),
        writeOther: (_key, text) => response.writeOther(question.key, text),
    };

    return (
        <div className="flex flex-col gap-4">
            <div>
                <p className="mb-1.5 text-sm font-semibold text-primary">
                    Pregunta {number}
                    {question.required && ' · Obligatoria'}
                </p>
                <h4 className="text-question text-balance">{shown.title}</h4>
            </div>
            <AnswerInput
                question={shown}
                response={answering}
                describedBy={undefined}
                phone
            />
        </div>
    );
}
