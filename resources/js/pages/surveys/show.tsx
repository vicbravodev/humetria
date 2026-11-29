import { Head, setLayoutProps, usePage } from '@inertiajs/react';
import { useState } from 'react';
import ApplicationList from '@/components/surveys/detail/application-list';
import PeopleCard from '@/components/surveys/detail/people-card';
import ShareDialog from '@/components/surveys/detail/share-dialog';
import SurveyDetailHeader from '@/components/surveys/detail/survey-detail-header';
import VersionsCard from '@/components/surveys/detail/versions-card';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { surveysTrail } from '@/lib/surveys/trail';
import { index } from '@/routes/tenant/surveys';
import type {
    Paginated,
    SurveyApplicationRow,
    SurveyApplicationTab,
    SurveyDetail,
    SurveyPerson,
    SurveyVersionRow,
} from '@/types';

/** One survey: its applications, its versions and who sees it. Counts and states, never an answer. */
export default function SurveyShow(props: {
    survey: SurveyDetail;
    versions: SurveyVersionRow[];
    applications: Paginated<SurveyApplicationRow>;
    applicationTabs: Record<SurveyApplicationTab, number>;
    filters: { status: SurveyApplicationTab };
    people: SurveyPerson[];
    can: { manage: boolean };
}) {
    const tenantSlug = useTenantSlug();
    const { survey, can } = props;
    const url = usePage().url;
    const [sharing, setSharing] = useState(
        can.manage && url.includes('share=1'),
    );
    const shareButton = can.manage ? (
        <Button variant="outline" size="sm" onClick={() => setSharing(true)}>
            Compartir
        </Button>
    ) : null;

    setLayoutProps({
        breadcrumbs: surveysTrail(index.url(tenantSlug), {
            title: survey.name,
        }),
    });

    return (
        <>
            <Head title={survey.name} />
            <div className="flex w-full flex-col gap-8 px-4 py-6 md:px-10 md:pt-8 md:pb-16">
                <SurveyDetailHeader
                    survey={survey}
                    latestVersionId={props.versions[0]?.id ?? null}
                    open={props.applicationTabs.open}
                    shared={props.people.filter((p) => !p.creator).length}
                    canManage={can.manage}
                    onShare={() => setSharing(true)}
                />
                <div className="grid gap-6 lg:grid-cols-[minmax(0,1fr)_380px] lg:items-start">
                    <ApplicationList
                        surveyId={survey.id}
                        applications={props.applications}
                        tabs={props.applicationTabs}
                        status={props.filters.status}
                    />
                    <aside className="flex flex-col gap-4">
                        <VersionsCard
                            surveyId={survey.id}
                            versions={props.versions}
                            canManage={can.manage}
                        />
                        <PeopleCard
                            people={props.people}
                            action={shareButton}
                        />
                    </aside>
                </div>
            </div>
            {can.manage && (
                <ShareDialog
                    survey={survey}
                    people={props.people}
                    status={props.filters.status}
                    open={sharing}
                    onOpenChange={setSharing}
                />
            )}
        </>
    );
}
