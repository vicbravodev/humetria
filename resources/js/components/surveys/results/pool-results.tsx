import { Filter, Lock } from 'lucide-react';
import Notice from '@/components/humetria/notice';
import PageHeader from '@/components/humetria/page-header';
import PoolEmpty from '@/components/surveys/results/pool-empty';
import PoolFilter from '@/components/surveys/results/pool-filter';
import ResultsBody from '@/components/surveys/results/results-body';
import TrendSection from '@/components/surveys/results/trend-section';
import { NO_GROUP_MINIMUM } from '@/lib/group-minimum';
import { poolText } from '@/lib/surveys/results-text';
import type { PageFact, SurveyResultsPage } from '@/types';

type Pool = Extract<SurveyResultsPage['scope'], { kind: 'pool' }>;

function poolFacts(pool: Pool, anonymous: boolean): PageFact[] {
    const chosen =
        pool.field !== null && pool.value !== null
            ? [{ icon: Filter, text: `${pool.field.label} = ${pool.value}` }]
            : [];

    return [
        ...chosen,
        {
            icon: Lock,
            text: anonymous
                ? 'Solo aplicaciones cerradas que llegaron a su mínimo'
                : 'Identificada: se suma en vivo',
        },
    ];
}

/** A survey summed over the applications with one value of a field: the same reading as an application, plus its trend. */
export default function PoolResults({
    page,
    pool,
}: {
    page: SurveyResultsPage;
    pool: Pool;
}) {
    const { survey, summary } = page;
    const anonymous = survey.mode === 'anonymous';
    const facts = poolFacts(pool, anonymous);

    return (
        <>
            <PageHeader
                caption={`${survey.name} · ${anonymous ? 'Anónima' : 'Identificada'}`}
                title="Resultados sumados"
                facts={facts}
            />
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
                    anonymous,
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
                        intro: 'Las comparaciones usan solo aplicaciones que llegaron a su mínimo.',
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
