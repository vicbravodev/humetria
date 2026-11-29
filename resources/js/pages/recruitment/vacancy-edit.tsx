import { Head, setLayoutProps } from '@inertiajs/react';
import PageHeader from '@/components/humetria/page-header';
import AiAnalyzeButton from '@/components/recruitment/ai-analyze-button';
import InterviewKitSection from '@/components/recruitment/interview-kit-section';
import VacancyForm from '@/components/recruitment/vacancy-form';
import { Badge } from '@/components/ui/badge';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { aiVacancyId } from '@/lib/recruitment/vacancy-form';
import { VACANCY_STATUS } from '@/lib/recruitment/vacancies';
import { recruitmentTrail } from '@/lib/recruitment/trail';
import { index } from '@/routes/tenant/recruitment/vacancies';
import type { VacancyEditorProps } from '@/types';

/**
 * A vacancy, new or being changed: what it is, what it pays, what it asks for, who decides and who sees it; from 1280 px
 * the column beside it holds the index of its sections and the save buttons.
 */
export default function RecruitmentVacancyEdit(props: VacancyEditorProps) {
    const tenantSlug = useTenantSlug();
    const vacancy = props.vacancy;
    const title = vacancy === null ? 'Nueva vacante' : vacancy.title;
    const status = vacancy === null ? null : VACANCY_STATUS[vacancy.status];
    const aiId = aiVacancyId(vacancy, props.aiAvailable);

    setLayoutProps({
        breadcrumbs: recruitmentTrail(
            { title: 'Vacantes', href: index(tenantSlug) },
            vacancy === null ? 'Nueva vacante' : 'Editar',
        ),
    });

    return (
        <>
            <Head title={title} />
            <div className="flex w-full flex-col gap-8 px-4 py-6 md:px-10 md:pt-8 md:pb-16">
                <div className="flex w-full max-w-[880px] flex-col gap-8 xl:max-w-[1152px]">
                    <PageHeader
                        caption={
                            vacancy?.locked === true
                                ? 'Vacante · de una requisición aprobada'
                                : 'Vacante'
                        }
                        title={title}
                        status={
                            status === null ? undefined : (
                                <Badge variant={status.variant}>
                                    {status.label}
                                </Badge>
                            )
                        }
                        description="Lo que captures aquí arma el anuncio, el kit de entrevista y lo que la IA revisa en cada CV."
                    >
                        {aiId !== null && <AiAnalyzeButton vacancyId={aiId} />}
                    </PageHeader>
                    <VacancyForm page={props} aiVacancyId={aiId} />
                    {vacancy !== null && (
                        <div
                            data-test="kit-column"
                            className="xl:grid xl:grid-cols-[minmax(0,880px)_240px] xl:gap-8"
                        >
                            <InterviewKitSection
                                vacancyId={vacancy.id}
                                kits={props.kits}
                                criteria={props.criteria}
                                defaultAnchors={props.defaultAnchors}
                                aiVacancyId={aiId}
                            />
                        </div>
                    )}
                </div>
            </div>
        </>
    );
}
