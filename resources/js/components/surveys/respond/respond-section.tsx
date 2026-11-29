import FlowProgress from '@/components/humetria/flow-progress';
import RespondQuestion from '@/components/surveys/respond/respond-question';
import type { SurveyResponse } from '@/hooks/use-survey-response';
import { focusOnMount } from '@/lib/focus';
import { questionNumbers } from '@/lib/survey-answers';
import type { Section } from '@/lib/survey-definition';

/** One section per screen (boards ContestarSeccion, ContestarIndice): where the person is, its title and its questions. */
export default function RespondSection({
    section,
    surveyTitle,
    response,
}: {
    section: Section;
    /** The title of a section that has none. */
    surveyTitle: string;
    response: SurveyResponse;
}) {
    const numbers = questionNumbers(response.shown, section.key);

    return (
        <section className="flex w-full flex-col gap-6">
            <FlowProgress
                label={`Sección ${response.position} de ${response.total}`}
                left={null}
                value={response.position - 1}
                max={response.total}
            />
            <h1
                ref={focusOnMount}
                tabIndex={-1}
                className="text-[26px] leading-[34px] font-semibold tracking-[-0.01em] text-balance focus:outline-none"
            >
                {section.title === '' ? surveyTitle : section.title}
            </h1>
            {section.questions.map((question) => (
                <RespondQuestion
                    key={question.key}
                    question={question}
                    number={numbers[question.key] ?? 0}
                    response={response}
                />
            ))}
        </section>
    );
}
