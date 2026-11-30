import { Form } from '@inertiajs/react';
import { useState } from 'react';
import AiAnalysisFindings from '@/components/recruitment/ai-analysis-findings';
import VacancyJobSection from '@/components/recruitment/vacancy-job-section';
import VacancyProfileSection from '@/components/recruitment/vacancy-profile-section';
import VacancyPublicationSection from '@/components/recruitment/vacancy-publication-section';
import VacancyQuestionsSection from '@/components/recruitment/vacancy-questions-section';
import VacancySaveBar from '@/components/recruitment/vacancy-save-bar';
import VacancySalarySection from '@/components/recruitment/vacancy-salary-section';
import VacancyTeamSection from '@/components/recruitment/vacancy-team-section';
import { useProfileDraft } from '@/hooks/use-profile-draft';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { BLANK_VACANCY, initialText } from '@/lib/recruitment/vacancy-form';
import { store, update } from '@/routes/tenant/recruitment/vacancies';
import type { VacancyEditorProps } from '@/types';

/**
 * The editor of a vacancy as one form, by sections (Puesto, Salario, Perfil y criterios, Preguntas, Equipo, Publicación):
 * everything is saved together from the bar that stays in sight, and «Publicar vacante» saves and then publishes.
 */
export default function VacancyForm({
    page,
    aiVacancyId,
}: {
    page: VacancyEditorProps;
    /** The saved vacancy the AI may read; null when it may not. */
    aiVacancyId: string | null;
}) {
    const tenantSlug = useTenantSlug();
    const vacancy = page.vacancy;
    const fields = vacancy ?? BLANK_VACANCY;
    // The tabulator's figure for the grade: the saved one first, then that of each grade chosen.
    const [suggestion, setSuggestion] = useState(page.tabulator);
    // Each save that went through: the findings start again, without the reminder to save what they changed.
    const [saves, setSaves] = useState(0);
    const profile = useProfileDraft(
        initialText(fields.description),
        page.criteria,
    );
    const form =
        vacancy === null
            ? store.form(tenantSlug)
            : update.form({ tenant: tenantSlug, vacancy: vacancy.id });

    return (
        <Form
            {...form}
            options={{ preserveScroll: true }}
            onSuccess={() => setSaves((count) => count + 1)}
            noValidate
            className="flex flex-col gap-8 xl:grid xl:grid-cols-[minmax(0,880px)_240px] xl:items-start"
        >
            {({ errors, processing }) => (
                <>
                    <div className="flex min-w-0 flex-col gap-8">
                        {page.analysis !== null && (
                            <AiAnalysisFindings
                                key={saves}
                                analysis={page.analysis}
                                draft={profile.draft}
                                onAct={profile.act}
                            />
                        )}
                        <VacancyJobSection
                            vacancy={fields}
                            errors={errors}
                            onGrade={setSuggestion}
                        />
                        <VacancySalarySection
                            vacancy={fields}
                            suggestion={suggestion}
                            errors={errors}
                        />
                        <VacancyProfileSection
                            vacancy={fields}
                            profile={profile}
                            errors={errors}
                            aiVacancyId={aiVacancyId}
                        />
                        <VacancyQuestionsSection
                            initial={page.questions}
                            errors={errors}
                        />
                        <VacancyTeamSection
                            vacancy={fields}
                            people={{
                                hiringManagers: page.hiringManagers,
                                interviewers: page.interviewers,
                                aiAvailable: page.aiAvailable,
                            }}
                            errors={errors}
                        />
                        <VacancyPublicationSection
                            vacancy={vacancy}
                            page={page}
                            form={{ errors, processing }}
                        />
                    </div>
                    <VacancySaveBar
                        page={page}
                        processing={processing}
                        error={errors['vacancy']}
                    />
                </>
            )}
        </Form>
    );
}
