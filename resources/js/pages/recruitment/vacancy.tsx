import { Head, setLayoutProps } from '@inertiajs/react';
import AiOpportunities from '@/components/recruitment/ai-opportunities';
import PipelineBoard from '@/components/recruitment/pipeline-board';
import PipelineClosedSummary from '@/components/recruitment/pipeline-closed-summary';
import PipelineHeader from '@/components/recruitment/pipeline-header';
import PipelineKnockoutNotice from '@/components/recruitment/pipeline-knockout-notice';
import PipelineToolbar from '@/components/recruitment/pipeline-toolbar';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import type { Option } from '@/lib/option-search';
import { boardQuery } from '@/lib/recruitment/pipeline';
import { recruitmentTrail } from '@/lib/recruitment/trail';
import { index, show } from '@/routes/tenant/recruitment/vacancies';
import type {
    PipelineKnockout,
    PipelineLane,
    PipelineVacancy,
    PipelineView,
} from '@/types';

/**
 * The process of a vacancy: a lane per stage with its first cards, the views of who is in process, rejected or withdrawn,
 * the warning of those who failed a knockout question, and the bulk bar. No dragging: each card moves from its menu.
 */
export default function RecruitmentVacancy({
    vacancy,
    view,
    counts,
    knockout,
    filters,
    stage,
    page,
    lanes,
    reasons,
    sources,
    canReview,
    canManage,
    aiOpportunities,
}: {
    vacancy: PipelineVacancy;
    view: PipelineView;
    counts: Record<PipelineView, number>;
    knockout: PipelineKnockout;
    filters: { q: string };
    stage: string | null;
    page: number;
    lanes: PipelineLane[];
    reasons: Option[];
    sources: Option[];
    canReview: boolean;
    canManage: boolean;
    /** «Áreas de oportunidad»: a closed vacancy, where the AI is on, for whoever manages vacancies. */
    aiOpportunities: boolean;
}) {
    const tenantSlug = useTenantSlug();
    const route = { tenant: tenantSlug, vacancy: vacancy.id };
    const query = { view, q: filters.q, knockout: knockout.only, stage, page };

    setLayoutProps({
        breadcrumbs: recruitmentTrail(
            { title: 'Vacantes', href: index.url(tenantSlug) },
            vacancy.title,
        ),
    });

    return (
        <>
            <Head title={vacancy.title} />
            <div className="flex w-full min-w-0 flex-col gap-6 px-4 pt-6 pb-24 md:gap-8 md:px-10 md:pt-8 md:pb-16">
                <PipelineHeader
                    vacancy={vacancy}
                    canManage={canManage}
                    sources={canReview ? sources : null}
                />
                {vacancy.closed !== null && (
                    <PipelineClosedSummary
                        vacancyId={vacancy.id}
                        closed={vacancy.closed}
                        counts={counts}
                    />
                )}
                {aiOpportunities && <AiOpportunities vacancyId={vacancy.id} />}
                <PipelineToolbar
                    vacancyId={vacancy.id}
                    query={query}
                    counts={counts}
                    searchable={canReview}
                />
                {view === 'active' && (
                    <PipelineKnockoutNotice
                        knockout={knockout}
                        only={show.url(route, {
                            query: boardQuery({
                                ...query,
                                knockout: true,
                                page: 1,
                            }),
                        })}
                        all={show.url(route, {
                            query: boardQuery({
                                ...query,
                                knockout: false,
                                page: 1,
                            }),
                        })}
                    />
                )}
                <PipelineBoard
                    vacancyId={vacancy.id}
                    lanes={lanes}
                    query={query}
                    review={canReview ? { reasons } : null}
                />
                <p className="text-sm text-muted-foreground">
                    Una postulación avanza solo cuando alguien la mueve. A
                    Oferta llega al enviar la oferta y a Contratados al
                    contratar.
                </p>
            </div>
        </>
    );
}
