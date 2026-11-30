import { Link } from '@inertiajs/react';
import Notice from '@/components/humetria/notice';
import CsvDownload from '@/components/surveys/results/csv-download';
import ResultsBody from '@/components/surveys/results/results-body';
import ResultsHeader from '@/components/surveys/results/results-header';
import ResultsWaiting from '@/components/surveys/results/results-waiting';
import TextsCard from '@/components/surveys/results/texts-card';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { NO_GROUP_MINIMUM } from '@/lib/group-minimum';
import { resultsCsvUrl } from '@/lib/surveys/results-csv';
import { results as pool } from '@/routes/tenant/surveys';
import {
    respondents,
    results,
    texts,
} from '@/routes/tenant/surveys/applications';
import type { SurveyResultsApplication, SurveyResultsPage } from '@/types';

/** The results of one application: the summary, the findings, what to attend first, each question and how it is made. */
export default function ApplicationResults({
    page,
    application,
}: {
    page: SurveyResultsPage;
    application: SurveyResultsApplication;
}) {
    const tenantSlug = useTenantSlug();
    const { survey, summary } = page;
    const compared = application.fields[0];
    const route: [string, string, string] = [
        tenantSlug,
        survey.id,
        application.id,
    ];

    return (
        <>
            <ResultsHeader
                survey={survey}
                application={application}
                minGroup={page.minGroup}
            >
                <CsvDownload url={resultsCsvUrl(tenantSlug, page)} />
                {page.can.respondents && (
                    <Button variant="outline" asChild>
                        <Link href={respondents.url(route)}>
                            Ver por persona
                        </Link>
                    </Button>
                )}
                {compared !== undefined && (
                    <Button variant="outline" asChild>
                        <Link
                            href={pool.url([tenantSlug, survey.id], {
                                query: {
                                    field: compared.key,
                                    value: compared.value,
                                },
                            })}
                        >
                            Comparar con otras aplicaciones
                        </Link>
                    </Button>
                )}
            </ResultsHeader>
            {page.minGroupWarning && <Notice>{NO_GROUP_MINIMUM}</Notice>}
            {!page.available || summary === null ? (
                <ResultsWaiting
                    anonymous={survey.mode === 'anonymous'}
                    closesOn={application.closesOn}
                />
            ) : (
                <ResultsBody
                    page={page}
                    summary={summary}
                    reading={{
                        scope: 'application',
                        against:
                            page.previous === null
                                ? null
                                : 'la aplicación anterior',
                        intro:
                            page.previous === null
                                ? ''
                                : `Se comparan con «${page.previous}», la aplicación anterior con las mismas preguntas.`,
                        cutUrl: page.cuts
                            ? (cut) =>
                                  results.url(
                                      route,
                                      cut === null
                                          ? undefined
                                          : { query: { cut } },
                                  )
                            : null,
                        texts: (result) => (
                            <TextsCard
                                url={texts.url(route)}
                                question={result.key}
                                total={result.textCount ?? 0}
                            />
                        ),
                    }}
                />
            )}
        </>
    );
}
