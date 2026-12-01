import { Head, setLayoutProps } from '@inertiajs/react';
import { ClipboardList, Factory } from 'lucide-react';
import EmptyState from '@/components/humetria/empty-state';
import PageHeader from '@/components/humetria/page-header';
import SurveyLaunchForm from '@/components/seating/survey-launch-form';
import SurveyProgress from '@/components/seating/survey-progress';
import SurveyResults from '@/components/seating/survey-results';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { groupsShownText } from '@/lib/group-minimum';
import { survey as surveyRoute } from '@/routes/tenant/seating';
import { seatingCrumbs } from '@/lib/seating/crumbs';
import type { SurveyRecord, SurveyResults as Results } from '@/types';

export default function SeatingSurvey({
    workCenter,
    survey,
    results,
    canLaunch,
    firstClosesOn,
    minGroup,
}: {
    workCenter: { id: string; name: string };
    survey: SurveyRecord | null;
    results: Results | null;
    canLaunch: boolean;
    /** Tomorrow in Mexico City: the first last day the launch accepts. */
    firstClosesOn: string;
    minGroup: number;
}) {
    const tenantSlug = useTenantSlug();
    setLayoutProps({
        breadcrumbs: seatingCrumbs(tenantSlug, workCenter, {
            title: 'Encuesta',
        }),
    });

    return (
        <>
            <Head title={`Encuesta · ${workCenter.name}`} />
            <div className="flex w-full flex-col gap-8 px-4 py-6 md:px-10 md:py-8">
                <PageHeader
                    title="Encuesta confidencial"
                    description={`Pregunta a todo el centro por sus asientos y sus descansos. Las respuestas son anónimas. ${groupsShownText(minGroup)}`}
                    facts={[{ icon: Factory, text: workCenter.name }]}
                >
                    {canLaunch && (
                        <SurveyLaunchForm
                            workCenterId={workCenter.id}
                            firstClosesOn={firstClosesOn}
                        />
                    )}
                </PageHeader>
                {survey !== null && survey.status === 'active' && (
                    <SurveyProgress
                        survey={survey}
                        workCenterId={workCenter.id}
                    />
                )}
                {survey === null && (
                    <EmptyState
                        icon={ClipboardList}
                        title="Aún no hay encuesta en este centro"
                        {...(canLaunch
                            ? {
                                  action: (
                                      <SurveyLaunchForm
                                          workCenterId={workCenter.id}
                                          firstClosesOn={firstClosesOn}
                                      />
                                  ),
                              }
                            : {})}
                    >
                        Al lanzarla, cada persona activa del centro recibe su
                        invitación; tú eliges el último día para contestar.
                    </EmptyState>
                )}
                {results !== null && (
                    <SurveyResults
                        url={surveyRoute.url([tenantSlug, workCenter.id])}
                        results={results}
                        minGroup={minGroup}
                    />
                )}
            </div>
        </>
    );
}
