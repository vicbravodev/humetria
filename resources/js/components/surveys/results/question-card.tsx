import type { ReactNode } from 'react';
import ProtectedCell from '@/components/humetria/protected-cell';
import GroupList from '@/components/surveys/results/group-list';
import QuestionBody from '@/components/surveys/results/question-body';
import { tooFewText } from '@/lib/group-minimum';
import { questionTypeLabel } from '@/lib/surveys/question-types';
import { cn } from '@/lib/utils';
import type { SurveyQuestionResult } from '@/types';

/** How many answered a question, in words; a multiple choice counts people, not marks. */
function countLine(result: SurveyQuestionResult): string {
    const pooled =
        result.applications === null
            ? ''
            : ` · ${result.applications.entered} de ${result.applications.of} ${result.applications.of === 1 ? 'aplicación' : 'aplicaciones'}`;

    return result.hidden ? pooled.slice(3) : `${answers(result)}${pooled}`;
}

function answers(result: SurveyQuestionResult): string {
    const base = result.base ?? 0;
    if (result.type === 'multiple_choice') {
        return `${base} ${base === 1 ? 'persona eligió' : 'personas eligieron'} al menos una`;
    }

    return `${base} ${base === 1 ? 'respuesta' : 'respuestas'}`;
}

/**
 * One question of the detail: its place and type, how many answered and what it says; under a cut, its groups. A question
 * under its minimum shows only that it is protected.
 */
export default function QuestionCard({
    result,
    context,
    children,
}: {
    result: SurveyQuestionResult;
    context: {
        number: number;
        main: boolean;
        minGroup: number;
        recommendFloor: number;
        cut: string | null;
        /** Whether «Leer comentarios» leads here: the first open question. */
        anchor?: boolean;
    };
    /** What replaces the body (the texts of an open question). */
    children?: ReactNode;
}) {
    const caption = `Pregunta ${context.number} · ${questionTypeLabel(result.type)}${context.main ? ' · pregunta principal' : ''}`;

    return (
        <section
            id={context.anchor === true ? 'textos' : undefined}
            className={cn(
                'flex min-w-0 scroll-mt-6 flex-col gap-5 card p-5 sm:p-6',
                children !== undefined && 'lg:col-span-2',
            )}
            aria-label={`Pregunta ${context.number}`}
        >
            <header className="flex flex-col gap-1">
                <p className="text-caption text-muted-foreground uppercase">
                    {caption}
                </p>
                <h3 className="text-lg font-semibold text-pretty">
                    {result.title}
                </h3>
                {countLine(result) !== '' && (
                    <p className="text-sm text-muted-foreground">
                        {countLine(result)}
                    </p>
                )}
                {result.wordingChanged && (
                    <p className="text-sm text-muted-foreground">
                        La redacción cambió entre versiones.
                    </p>
                )}
            </header>
            {result.hidden ? (
                <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                    <ProtectedCell />
                    <span className="text-sm text-muted-foreground">
                        {tooFewText(context.minGroup, 'respuestas')}
                    </span>
                </div>
            ) : (
                (children ?? (
                    <QuestionBody
                        result={result}
                        recommendFloor={context.recommendFloor}
                    />
                ))
            )}
            {context.cut !== null && result.groups !== null && (
                <GroupList
                    result={result}
                    cut={context.cut}
                    recommendFloor={context.recommendFloor}
                />
            )}
        </section>
    );
}
