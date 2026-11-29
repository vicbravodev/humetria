import { Head, setLayoutProps } from '@inertiajs/react';
import ApplicationResults from '@/components/surveys/results/application-results';
import PoolResults from '@/components/surveys/results/pool-results';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { surveysTrail } from '@/lib/surveys/trail';
import { index, show } from '@/routes/tenant/surveys';
import type { SurveyResultsPage } from '@/types';

/** The results of an application of a survey, or of the sum of its applications by a field: only what its minimums let show, never an answer. */
export default function SurveyResults(props: SurveyResultsPage) {
    const tenantSlug = useTenantSlug();
    const { survey, scope } = props;

    setLayoutProps({
        breadcrumbs: surveysTrail(
            index.url(tenantSlug),
            { title: survey.name, href: show.url([tenantSlug, survey.id]) },
            {
                title:
                    scope.kind === 'pool' ? 'Resultados sumados' : 'Resultados',
            },
        ),
    });

    return (
        <>
            <Head title={`Resultados de la encuesta · ${survey.name}`} />
            <div className="flex w-full flex-col gap-8 px-4 py-6 md:px-10 md:pt-8 md:pb-16">
                {scope.kind === 'application' ? (
                    <ApplicationResults
                        page={props}
                        application={scope.application}
                    />
                ) : (
                    <PoolResults page={props} pool={scope} />
                )}
            </div>
        </>
    );
}
