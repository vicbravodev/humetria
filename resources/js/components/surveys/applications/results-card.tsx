import { Button } from '@/components/ui/button';
import type { SurveyMode } from '@/lib/survey-definition';
import { resultsNote } from '@/lib/surveys/application-text';
import type { ApplicationStatus } from '@/lib/surveys/detail-text';

/**
 * «Resultados»: when they can be read. Their pages come with the reading of results (Task 16): until then the button is
 * there, disabled, with no address to fail.
 */
export default function ResultsCard({
    mode,
    status,
    closesText,
    minGroup,
}: {
    mode: SurveyMode;
    status: ApplicationStatus;
    closesText: string;
    minGroup: number;
}) {
    const note = resultsNote(mode, { status, closesText, minGroup });

    return (
        <section
            className="flex flex-col gap-3 card p-5 sm:p-6"
            aria-labelledby="resultados"
        >
            <h2 id="resultados" className="text-lg font-semibold">
                Resultados
            </h2>
            <p className="text-muted-foreground">{note.text}</p>
            <div>
                <Button variant="outline" disabled>
                    {note.button}
                </Button>
            </div>
        </section>
    );
}
