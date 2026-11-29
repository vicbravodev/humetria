import ProgressBar from '@/components/humetria/progress-bar';
import type { SurveyMode } from '@/lib/survey-definition';
import { answersNote } from '@/lib/surveys/application-text';

/** «Respuestas»: how many came in by the open link, against the people expected when RH said how many. */
export default function AnswersCard({
    answered,
    expected,
    mode,
}: {
    answered: number;
    expected: number | null;
    mode: SurveyMode;
}) {
    return (
        <article className="flex flex-col gap-3 card p-5">
            <p className="text-caption text-muted-foreground uppercase">
                Respuestas
            </p>
            <p>
                <span className="text-3xl font-semibold tabular-nums">
                    {answered}
                </span>{' '}
                <span className="text-muted-foreground">
                    {expected === null
                        ? answered === 1
                            ? 'respuesta'
                            : 'respuestas'
                        : `de ${expected} esperadas`}
                </span>
            </p>
            {expected !== null && (
                <ProgressBar
                    value={answered}
                    max={expected}
                    label={`${answered} de ${expected} respuestas esperadas`}
                />
            )}
            <p className="text-sm text-muted-foreground">
                {answersNote(mode, expected)}
            </p>
        </article>
    );
}
