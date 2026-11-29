import type { ReactNode } from 'react';
import FindingsList from '@/components/surveys/results/findings-list';
import PrioritySection from '@/components/surveys/results/priority-section';
import QuestionDetail from '@/components/surveys/results/question-detail';
import ReportNote from '@/components/surveys/results/report-note';
import ResultsSummary from '@/components/surveys/results/results-summary';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import type { FindingScope } from '@/lib/surveys/results-text';
import { builder } from '@/routes/tenant/surveys';
import type {
    SurveyCut,
    SurveyQuestionResult,
    SurveyResultsPage,
    SurveyResultsSummary,
} from '@/types';

/**
 * What results read, for an application or a sum: the summary, the findings, what to attend first, each question and how
 * the report is made. `trend` goes after the summary; `texts` is the body of an open question.
 */
export default function ResultsBody({
    page,
    summary,
    reading,
}: {
    page: SurveyResultsPage;
    summary: SurveyResultsSummary;
    reading: {
        scope: FindingScope;
        against: string | null;
        intro: string;
        cutUrl: ((cut: SurveyCut | null) => string) | null;
        texts: (result: SurveyQuestionResult) => ReactNode;
        trend?: ReactNode;
    };
}) {
    const tenantSlug = useTenantSlug();
    const { survey, floors } = page;
    const main = page.questions.find(
        (question) => question.key === page.mainKey,
    );

    return (
        <>
            <ResultsSummary
                summary={summary}
                against={reading.against}
                recommendFloor={floors.recommend}
            />
            {reading.trend}
            <FindingsList
                findings={page.findings}
                scope={reading.scope}
                intro={reading.intro}
            />
            <PrioritySection
                matrix={page.matrix}
                recommend={main?.type === 'recommend'}
                floor={floors.recommend}
            />
            <QuestionDetail
                questions={page.questions}
                context={{
                    mainKey: page.mainKey,
                    minGroup: page.minGroup,
                    recommendFloor: floors.recommend,
                    cut: page.cut,
                    cutUrl: reading.cutUrl,
                }}
                texts={reading.texts}
            />
            <ReportNote
                anonymous={survey.mode === 'anonymous'}
                minGroup={page.minGroup}
                recommendFloor={floors.recommend}
                builderUrl={
                    page.builderVersionId === null
                        ? null
                        : builder.url([
                              tenantSlug,
                              survey.id,
                              page.builderVersionId,
                          ])
                }
            />
        </>
    );
}
