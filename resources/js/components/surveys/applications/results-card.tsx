import { Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import type { SurveyMode } from '@/lib/survey-definition';
import { resultsNote } from '@/lib/surveys/application-text';
import type { ApplicationStatus } from '@/lib/surveys/detail-text';
import { respondents, results } from '@/routes/tenant/surveys/applications';

/**
 * «Resultados»: when they can be read (an anonymous application once it closed, an identified one from its launch), a link
 * to them and, when identified, to the view by person. Until then the button is there, disabled, with no address to fail.
 */
export default function ResultsCard({
    mode,
    status,
    closesText,
    minGroup,
    surveyId,
    applicationId,
    readable,
}: {
    mode: SurveyMode;
    status: ApplicationStatus;
    closesText: string;
    minGroup: number;
    surveyId: string;
    applicationId: string;
    readable: boolean;
}) {
    const tenantSlug = useTenantSlug();
    const note = resultsNote(mode, { status, closesText, minGroup });
    const route: [string, string, string] = [
        tenantSlug,
        surveyId,
        applicationId,
    ];

    return (
        <section
            className="flex flex-col gap-3 card p-5 sm:p-6"
            aria-labelledby="resultados"
        >
            <h2 id="resultados" className="text-lg font-semibold">
                Resultados
            </h2>
            <p className="text-muted-foreground">{note.text}</p>
            {readable ? (
                <div className="flex flex-wrap gap-2">
                    <Button variant="outline" asChild>
                        <Link href={results.url(route)}>Ver resultados</Link>
                    </Button>
                    {mode === 'identified' && (
                        <Button variant="outline" asChild>
                            <Link href={respondents.url(route)}>
                                {note.button}
                            </Link>
                        </Button>
                    )}
                </div>
            ) : (
                <div>
                    <Button variant="outline" disabled>
                        {note.button}
                    </Button>
                </div>
            )}
        </section>
    );
}
