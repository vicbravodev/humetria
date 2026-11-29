import { Head, setLayoutProps } from '@inertiajs/react';
import NewApplicationForm from '@/components/surveys/applications/new-application-form';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import type { ApplicationDraft } from '@/lib/surveys/new-application';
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
    /** A draft opened again to change it; absent for a new one. */
    draft?: ApplicationDraft;
}) {
    const tenantSlug = useTenantSlug();

    setLayoutProps({
        breadcrumbs: surveysTrail(
            index.url(tenantSlug),
            {
                title: props.survey.name,
                href: show.url([tenantSlug, props.survey.id]),
            },
            {
                title:
                    props.draft === undefined
                        ? 'Nueva aplicación'
                        : 'Editar borrador',
            },
        ),
    });

    return (
        <>
            <Head
                title={
                    props.draft === undefined
                        ? 'Nueva aplicación'
                        : 'Editar borrador'
                }
            />
            <div className="flex w-full flex-col gap-8 px-4 py-6 md:px-10 md:pt-8 md:pb-16">
                <NewApplicationForm {...props} draft={props.draft ?? null} />
            </div>
        </>
    );
}
