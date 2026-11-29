import { Badge } from '@/components/ui/badge';
import type { FindingScope } from '@/lib/surveys/results-text';
import { findingText, impactLabel } from '@/lib/surveys/results-text';
import type { SurveyFinding } from '@/types';

/** «Lo que dicen los datos»: five findings at most, the one that matters most first, each with its next step. */
export default function FindingsList({
    findings,
    scope,
    intro,
}: {
    findings: SurveyFinding[];
    scope: FindingScope;
    /** What they are compared with, after how many there are. */
    intro: string;
}) {
    return (
        <section className="flex flex-col gap-4" aria-labelledby="hallazgos">
            <div className="flex flex-col gap-1">
                <h2 id="hallazgos" className="text-xl font-semibold">
                    Lo que dicen los datos
                </h2>
                <p className="text-sm text-muted-foreground">
                    {findings.length === 0
                        ? 'Todavía no hay hallazgos: aparecen cuando las preguntas llegan a su mínimo.'
                        : `${findings.length === 1 ? 'Un hallazgo' : `${findings.length} hallazgos`}, del que más importa al que menos. ${intro}`}
                </p>
            </div>
            {findings.length > 0 && (
                <ol className="divide-y overflow-hidden card">
                    {findings.map((finding) => {
                        const copy = findingText(finding, scope);

                        return (
                            <li
                                key={finding.type}
                                className="grid gap-x-6 gap-y-2 px-5 py-4 sm:px-6 md:grid-cols-[180px_minmax(0,1fr)]"
                            >
                                <div className="flex min-w-0 flex-col items-start gap-1">
                                    <Badge
                                        variant={copy.variant}
                                        className="h-auto max-w-full text-left whitespace-normal"
                                    >
                                        {copy.label}
                                    </Badge>
                                    <span className="text-sm text-muted-foreground">
                                        {impactLabel(finding.impact)}
                                    </span>
                                </div>
                                <div className="flex min-w-0 flex-col gap-1">
                                    <p className="ph-mask font-medium text-pretty">
                                        {copy.text}
                                    </p>
                                    <p className="text-sm text-muted-foreground">
                                        <strong className="font-medium text-foreground">
                                            Siguiente paso:
                                        </strong>{' '}
                                        {copy.next}
                                    </p>
                                </div>
                            </li>
                        );
                    })}
                </ol>
            )}
        </section>
    );
}
