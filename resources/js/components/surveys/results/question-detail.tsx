import type { ReactNode } from 'react';
import CutPicker from '@/components/surveys/results/cut-picker';
import QuestionCard from '@/components/surveys/results/question-card';
import { hidesSmallGroups, NO_GROUP_MINIMUM } from '@/lib/group-minimum';
import type { SurveyCut, SurveyQuestionResult } from '@/types';

const CUT_NOUNS: Record<SurveyCut, string> = {
    work_center: 'centro',
    area: 'área',
    tenure_band: 'antigüedad',
};

function isOpen(result: SurveyQuestionResult): boolean {
    return result.type === 'short_text' || result.type === 'long_text';
}

/** «Detalle por pregunta»: every question in its card and, in an application that may be cut, one cut at a time. */
export default function QuestionDetail({
    questions,
    context,
    texts,
}: {
    questions: SurveyQuestionResult[];
    context: {
        mainKey: string | null;
        minGroup: number;
        recommendFloor: number;
        cut: SurveyCut | null;
        /** How to read the application under another cut; null where it may not be cut. */
        cutUrl: ((cut: SurveyCut | null) => string) | null;
    };
    /** The body of an open question: its texts. */
    texts: (result: SurveyQuestionResult) => ReactNode;
}) {
    const cutNoun = context.cut === null ? null : CUT_NOUNS[context.cut];
    const firstText = questions.find((result) => isOpen(result))?.key;

    return (
        <section className="flex flex-col gap-4" aria-labelledby="detalle">
            <div className="flex flex-wrap items-end justify-between gap-3">
                <div className="flex max-w-[640px] flex-col gap-1">
                    <h2 id="detalle" className="text-xl font-semibold">
                        Detalle por pregunta
                    </h2>
                    {context.cutUrl !== null && (
                        <p className="text-sm text-muted-foreground">
                            {hidesSmallGroups(context.minGroup)
                                ? `Un corte a la vez. Un grupo con menos de ${context.minGroup} respuestas sale protegido; si quedara uno solo, se protege otro para que no se deduzca restando. Los comentarios nunca se cortan.`
                                : `Un corte a la vez. ${NO_GROUP_MINIMUM}`}
                        </p>
                    )}
                </div>
                {context.cutUrl !== null && (
                    <CutPicker cut={context.cut} url={context.cutUrl} />
                )}
            </div>
            <div className="grid gap-4 lg:grid-cols-2">
                {questions.map((result, index) => {
                    return (
                        <QuestionCard
                            key={result.key}
                            result={result}
                            context={{
                                number: index + 1,
                                main: result.key === context.mainKey,
                                minGroup: context.minGroup,
                                recommendFloor: context.recommendFloor,
                                cut: cutNoun,
                                anchor: result.key === firstText,
                            }}
                        >
                            {isOpen(result) ? texts(result) : undefined}
                        </QuestionCard>
                    );
                })}
            </div>
        </section>
    );
}
