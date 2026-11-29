import { Head, setLayoutProps } from '@inertiajs/react';
import SurveysHome from '@/components/surveys/list/surveys-home';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { surveysTrail } from '@/lib/surveys/trail';
import { index } from '@/routes/tenant/surveys';
import type {
    OpenNowCard,
    Paginated,
    SurveyRow,
    SurveyTab,
    SurveyTemplate,
} from '@/types';

/** Encuestas: the custom surveys the person sees, with counts and states, never an answer. */
export default function SurveysIndex(props: {
    surveys: Paginated<SurveyRow>;
    filters: { q: string; tab: SurveyTab };
    tabs: Record<SurveyTab, number>;
    templates: SurveyTemplate[];
    minGroup: number;
    openNow: OpenNowCard[];
    can: { manage: boolean };
}) {
    const tenantSlug = useTenantSlug();

    setLayoutProps({ breadcrumbs: surveysTrail(index.url(tenantSlug)) });

    return (
        <>
            <Head title="Encuestas" />
            <div className="flex w-full flex-col gap-8 px-4 py-6 md:px-10 md:pt-8 md:pb-16">
                <SurveysHome {...props} canManage={props.can.manage} />
            </div>
        </>
    );
}
