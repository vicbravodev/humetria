import { Head, setLayoutProps } from '@inertiajs/react';
import NewApplicationForm from '@/components/surveys/applications/new-application-form';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { surveysTrail } from '@/lib/surveys/trail';
import { index, show } from '@/routes/tenant/surveys';
import type { ApplicationSurvey, NewApplicationField } from '@/types';

/** The form of a new application of a survey: what it applies and how; nothing of any answer. */
export default function SurveyNewApplication(props: {
    survey: ApplicationSurvey;
    version: number;
    fields: NewApplicationField[];
    today: string;
    minGroup: number;
    minRecommend: number;
    minComments: number;
}) {
    const tenantSlug = useTenantSlug();

    setLayoutProps({
        breadcrumbs: surveysTrail(
            index.url(tenantSlug),
            {
                title: props.survey.name,
                href: show.url([tenantSlug, props.survey.id]),
            },
            { title: 'Nueva aplicación' },
        ),
    });

    return (
        <>
            <Head title="Nueva aplicación" />
            <div className="flex w-full flex-col gap-8 px-4 py-6 md:px-10 md:pt-8 md:pb-16">
                <NewApplicationForm {...props} />
            </div>
        </>
    );
}
