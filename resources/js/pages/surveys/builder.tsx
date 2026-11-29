import { Head, setLayoutProps } from '@inertiajs/react';
import BuilderEditor from '@/components/surveys/builder/builder-editor';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import type { QuestionType } from '@/lib/survey-definition';
import { surveysTrail } from '@/lib/surveys/trail';
import { index, show } from '@/routes/tenant/surveys';
import type { BuilderSurvey, BuilderVersion } from '@/types';

/** The builder of a version of a survey: its questions, sections, rules and fields, with the preview on a phone. */
export default function SurveyBuilder(props: {
    survey: BuilderSurvey;
    version: BuilderVersion;
    allowedTypes: QuestionType[];
    can: { manage: boolean };
}) {
    const tenantSlug = useTenantSlug();
    const { survey, version } = props;

    setLayoutProps({
        breadcrumbs: surveysTrail(
            index.url(tenantSlug),
            { title: survey.name, href: show.url([tenantSlug, survey.id]) },
            { title: `Versión ${version.number}` },
        ),
    });

    return (
        <>
            <Head title={`${survey.name} · Versión ${version.number}`} />
            <div className="flex w-full flex-col gap-8 px-4 py-6 md:px-10 md:pt-8 md:pb-16">
                <BuilderEditor
                    key={version.id}
                    survey={survey}
                    version={version}
                    allowedTypes={props.allowedTypes}
                    canManage={props.can.manage}
                />
            </div>
        </>
    );
}
