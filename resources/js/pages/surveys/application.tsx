import { Head, setLayoutProps } from '@inertiajs/react';
import ApplicationView from '@/components/surveys/applications/application-view';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { surveysTrail } from '@/lib/surveys/trail';
import { index, show } from '@/routes/tenant/surveys';
import type { ApplicationPageProps } from '@/types';

/** One application of a survey: counts and states, never an answer nor who gave it. */
export default function SurveyApplication(props: ApplicationPageProps) {
    const tenantSlug = useTenantSlug();

    setLayoutProps({
        breadcrumbs: surveysTrail(
            index.url(tenantSlug),
            {
                title: props.survey.name,
                href: show.url([tenantSlug, props.survey.id]),
            },
            { title: props.application.name },
        ),
    });

    return (
        <>
            <Head title={props.application.name} />
            <div className="flex w-full flex-col gap-8 px-4 py-6 md:px-10 md:pt-8 md:pb-16">
                <ApplicationView {...props} />
            </div>
        </>
    );
}
