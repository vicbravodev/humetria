import ChoiceAnswer from '@/components/surveys/respond/choice-answer';
import MatrixAnswer from '@/components/surveys/respond/matrix-answer';
import RecommendAnswer from '@/components/surveys/respond/recommend-answer';
import ScaleAnswer from '@/components/surveys/respond/scale-answer';
import TextAnswer from '@/components/surveys/respond/text-answer';
import type { SurveyResponse } from '@/hooks/use-survey-response';
import type { Answer } from '@/lib/survey-answers';
import type { Question } from '@/lib/survey-definition';

const YES_NO = [
    { value: 'yes', label: 'Sí' },
    { value: 'no', label: 'No' },
];

function scaleOptions([low, high]: [string, string]) {
    return [1, 2, 3, 4, 5].map((point) => ({
        value: String(point),
        label:
            point === 1
                ? `1 · ${low}`
                : point === 5
                  ? `5 · ${high}`
                  : String(point),
    }));
}

function matrixValues(answer: Answer | undefined): (number | null)[] {
    return Array.isArray(answer)
        ? answer.map((item) => (typeof item === 'number' ? item : null))
        : [];
}

function numberOf(answer: Answer | undefined): number | undefined {
    return typeof answer === 'number' ? answer : undefined;
}

function textOf(answer: Answer | undefined): string {
    return typeof answer === 'string' ? answer : '';
}

/** The field a question is answered with, by its type. */
export default function AnswerInput({
    question,
    response,
    describedBy,
}: {
    question: Question;
    response: SurveyResponse;
    /** The id of its error, while it has one. */
    describedBy: string | undefined;
}) {
    const { key } = question;
    const answer = response.answers[key];
    const onAnswer = (value: Answer) => response.answer(key, value);

    switch (question.type) {
        case 'single_choice':
        case 'multiple_choice':
            return (
                <ChoiceAnswer
                    question={question}
                    answer={answer}
                    other={textOf(response.others[key])}
                    onAnswer={onAnswer}
                    onOther={(text) => response.writeOther(key, text)}
                    describedBy={describedBy}
                />
            );
        case 'scale':
            return (
                <ScaleAnswer
                    name={key}
                    legend={question.title}
                    options={scaleOptions(question.scaleLabels)}
                    answer={answer}
                    onAnswer={onAnswer}
                    describedBy={describedBy}
                />
            );
        case 'matrix':
            return (
                <MatrixAnswer
                    question={question}
                    values={matrixValues(answer)}
                    onChange={onAnswer}
                    describedBy={describedBy}
                />
            );
        case 'recommend':
            return (
                <RecommendAnswer
                    name={key}
                    title={question.title}
                    describedBy={describedBy}
                    value={numberOf(answer)}
                    onChange={onAnswer}
                />
            );
        case 'yes_no':
            return (
                <ScaleAnswer
                    name={key}
                    legend={question.title}
                    options={YES_NO}
                    answer={answer}
                    onAnswer={onAnswer}
                    describedBy={describedBy}
                />
            );
        default:
            return (
                <TextAnswer
                    question={question}
                    value={textOf(answer)}
                    describedBy={describedBy}
                    onChange={onAnswer}
                />
            );
    }
}
