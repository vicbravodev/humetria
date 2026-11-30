import { Filter, Lock } from 'lucide-react';
import Notice from '@/components/humetria/notice';
import PageHeader from '@/components/humetria/page-header';
import CsvDownload from '@/components/surveys/results/csv-download';
import PoolEmpty from '@/components/surveys/results/pool-empty';
import PoolFilter from '@/components/surveys/results/pool-filter';
import ResultsBody from '@/components/surveys/results/results-body';
import TrendSection from '@/components/surveys/results/trend-section';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { hidesSmallGroups, NO_GROUP_MINIMUM } from '@/lib/group-minimum';
import { resultsCsvUrl } from '@/lib/surveys/results-csv';
import { poolText } from '@/lib/surveys/results-text';
import type { PageFact, SurveyResultsPage } from '@/types';

type Pool = Extract<SurveyResultsPage['scope'], { kind: 'pool' }>;

/** What the sum keeps out, in a few words: no promise of protection without a minimum per group. */
function keptOut(minimum: number | null): string {
    if (minimum === null) {
        return 'Identificada: se suma en vivo';
    }

    return hidesSmallGroups(minimum)
        ? 'Solo aplicaciones cerradas que llegaron a su mínimo'
        : 'Solo aplicaciones cerradas · sin mínimo por grupo';
}

function poolIntro(minimum: number | null): string {
    return minimum !== null && hidesSmallGroups(minimum)
        ? 'Las comparaciones usan solo aplicaciones que llegaron a su mínimo.'
        : '';
}

function poolFacts(pool: Pool, minimum: number | null): PageFact[] {
    const chosen =
        pool.field !== null && pool.value !== null
            ? [{ icon: Filter, text: `${pool.field.label} = ${pool.value}` }]
            : [];

    return [...chosen, { icon: Lock, text: keptOut(minimum) }];
}

/** A survey summed over the applications with one value of a field: the same reading as an application, plus its trend. */
export default function PoolResults({
    page,
    pool,
}: {
    page: SurveyResultsPage;
    pool: Pool;
}) {
    const tenantSlug = useTenantSlug();
    const { survey, summary } = page;
    const anonymous = survey.mode === 'anonymous';
    const minimum = anonymous ? page.minGroup : null;
    const facts = poolFacts(pool, minimum);

    return (
        <>
            <PageHeader
                caption={`${survey.name} · ${anonymous ? 'Anónima' : 'Identificada'}`}
                title="Resultados sumados"
                facts={facts}
            >
                <CsvDownload url={resultsCsvUrl(tenantSlug, page)} />
            </PageHeader>
            <PoolFilter
                surveyId={survey.id}
                fields={pool.fields}
                field={pool.field}
                value={pool.value}
            >
                {poolText({
                    fields: pool.fields.length,
                    value: pool.value,
                    applications: pool.applications.length,
                    minGroup: minimum,
                })}
            </PoolFilter>
            {page.minGroupWarning && <Notice>{NO_GROUP_MINIMUM}</Notice>}
            {!page.available || summary === null ? (
                pool.fields.length > 0 && <PoolEmpty value={pool.value} />
            ) : (
                <ResultsBody
                    page={page}
                    summary={summary}
                    reading={{
                        scope: 'pool',
                        against: null,
                        intro: poolIntro(minimum),
                        cutUrl: null,
                        trend: page.trend !== null && (
                            <TrendSection
                                trend={page.trend}
                                value={pool.value ?? ''}
                            />
                        ),
                        texts: (result) => (
                            <p className="text-sm text-muted-foreground">
                                {result.textCount ?? 0} comentarios en la suma;
                                se leen en los resultados de cada aplicación.
                            </p>
                        ),
                    }}
                />
            )}
        </>
    );
}
