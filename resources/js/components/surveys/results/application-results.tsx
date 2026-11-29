import Notice from '@/components/humetria/notice';
import FindingsList from '@/components/surveys/results/findings-list';
import PrioritySection from '@/components/surveys/results/priority-section';
import QuestionDetail from '@/components/surveys/results/question-detail';
import ReportNote from '@/components/surveys/results/report-note';
import ResultsHeader from '@/components/surveys/results/results-header';
import ResultsSummary from '@/components/surveys/results/results-summary';
import ResultsWaiting from '@/components/surveys/results/results-waiting';
import TextsCard from '@/components/surveys/results/texts-card';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { NO_GROUP_MINIMUM } from '@/lib/group-minimum';
import { builder } from '@/routes/tenant/surveys';
import { results, texts } from '@/routes/tenant/surveys/applications';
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
    const anonymous = survey.mode === 'anonymous';
    const cutUrl = (cut: string | null) =>
        results.url(
            [tenantSlug, survey.id, application.id],
            cut === null ? undefined : { query: { cut } },
        );
    const main = page.questions.find(
        (question) => question.key === page.mainKey,
    );

    return (
        <>
            <ResultsHeader
                survey={survey}
                application={application}
                minGroup={page.minGroup}
            />
            {page.minGroupWarning && <Notice>{NO_GROUP_MINIMUM}</Notice>}
            {!page.available || summary === null ? (
                <ResultsWaiting
                    anonymous={anonymous}
                    closesOn={application.closesOn}
                />
            ) : (
                <>
                    <ResultsSummary
                        summary={summary}
                        against={
                            page.previous === null
                                ? null
                                : 'la aplicación anterior'
                        }
                        recommendFloor={page.floors.recommend}
                    />
                    <FindingsList
                        findings={page.findings}
                        scope="application"
                        intro={
                            page.previous === null
                                ? ''
                                : `Se comparan con «${page.previous}», la aplicación anterior con las mismas preguntas.`
                        }
                    />
                    <PrioritySection
                        matrix={page.matrix}
                        recommend={main?.type === 'recommend'}
                        floor={page.floors.recommend}
                    />
                    <QuestionDetail
                        questions={page.questions}
                        context={{
                            mainKey: page.mainKey,
                            minGroup: page.minGroup,
                            recommendFloor: page.floors.recommend,
                            cut: page.cut,
                            cutUrl: page.cuts ? cutUrl : null,
                        }}
                        texts={(result) => (
                            <TextsCard
                                url={texts.url([
                                    tenantSlug,
                                    survey.id,
                                    application.id,
                                ])}
                                question={result.key}
                                total={result.textCount ?? 0}
                            />
                        )}
                    />
                    <ReportNote
                        anonymous={anonymous}
                        minGroup={page.minGroup}
                        recommendFloor={page.floors.recommend}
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
            )}
        </>
    );
}
