import { Head, setLayoutProps } from '@inertiajs/react';
import RespondentList from '@/components/surveys/respondents/respondent-list';
import RespondentsHeader from '@/components/surveys/respondents/respondents-header';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import type {
    ApplicationStatus,
    EntryChannel,
} from '@/lib/surveys/detail-text';
import { surveysTrail } from '@/lib/surveys/trail';
import { index, show } from '@/routes/tenant/surveys';
import {
    respondents as respondentsRoute,
    results,
} from '@/routes/tenant/surveys/applications';
import type { Paginated, SurveyRespondent } from '@/types';

/** Who answered an application of an identified survey, by name: opening it goes to the audit log. */
export default function SurveyRespondents(props: {
    survey: { id: string; name: string };
    application: {
        id: string;
        name: string;
        status: ApplicationStatus;
        entry: EntryChannel;
    };
    answered: number;
    keyQuestions: string[];
    respondents: Paginated<SurveyRespondent>;
    tabs: { answered: number; pending: number | null };
    filters: { q: string; show: 'answered' | 'pending' };
}) {
    const tenantSlug = useTenantSlug();
    const { survey, application } = props;
    const route: [string, string, string] = [
        tenantSlug,
        survey.id,
        application.id,
    ];

    setLayoutProps({
        breadcrumbs: surveysTrail(
            index.url(tenantSlug),
            { title: survey.name, href: show.url([tenantSlug, survey.id]) },
            { title: 'Por persona' },
        ),
    });

    return (
        <>
            <Head title={`Por persona · ${application.name}`} />
            <div className="flex w-full flex-col gap-8 px-4 py-6 md:px-10 md:pt-8 md:pb-16">
                <RespondentsHeader
                    surveyName={survey.name}
                    application={application}
                    answered={props.answered}
                    resultsUrl={results.url(route)}
                />
                <RespondentList
                    url={respondentsRoute.url(route)}
                    respondents={props.respondents}
                    keys={props.keyQuestions}
                    filters={props.filters}
                    tabs={props.tabs}
                />
            </div>
        </>
    );
}
