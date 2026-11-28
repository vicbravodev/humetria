import AiAdDraft from '@/components/recruitment/ai-ad-draft';
import VacancyCriteria from '@/components/recruitment/vacancy-criteria';
import VacancyField from '@/components/recruitment/vacancy-field';
import VacancySection from '@/components/recruitment/vacancy-section';
import VacancyTextList from '@/components/recruitment/vacancy-text-list';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { initialText } from '@/lib/recruitment/vacancy-form';
import type { ProfileFields } from '@/lib/recruitment/vacancy-findings';
import type { VacancyEditing } from '@/types';

type Errors = Partial<Record<string, string>>;

/** «Perfil y criterios»: what the job is, its day to day, its benefits, whom it reports to and the criteria it is judged by. */
export default function VacancyProfileSection({
    vacancy,
    profile,
    errors,
    aiVacancyId,
}: {
    vacancy: VacancyEditing;
    /** The description and the criteria, held by the editor so the AI's drafts and findings can change them. */
    profile: ProfileFields;
    errors: Errors;
    aiVacancyId: string | null;
}) {
    return (
        <VacancySection
            id="vacancy-profile"
            title="Perfil y criterios"
            description="Cada criterio sale en el anuncio, en el kit de entrevista y en la evaluación de la IA. Lo indispensable descarta; lo deseable suma."
        >
            <VacancyField
                id="description"
                label="Descripción del puesto"
                error={errors['description']}
            >
                <Textarea
                    id="description"
                    name="description"
                    rows={5}
                    maxLength={5000}
                    value={profile.draft.description}
                    onChange={(event) =>
                        profile.setDescription(event.target.value)
                    }
                />
            </VacancyField>
            <VacancyTextList
                name="daily_tasks"
                legend="Tu día a día"
                list={{
                    initial: vacancy.dailyTasks,
                    max: 10,
                    add: 'Agregar tarea',
                    maxLength: 200,
                    error: errors['daily_tasks'],
                }}
            />
            <VacancyTextList
                name="benefits"
                legend="Prestaciones"
                list={{
                    initial: vacancy.benefits,
                    max: 12,
                    add: 'Agregar prestación',
                    maxLength: 120,
                    error: errors['benefits'],
                }}
            />
            <div className="grid gap-5 sm:grid-cols-[repeat(auto-fit,minmax(240px,1fr))]">
                <VacancyField
                    id="reports_to"
                    label="Reporta a"
                    hint="El puesto, no el nombre de la persona."
                    error={errors['reports_to']}
                >
                    <Input
                        id="reports_to"
                        name="reports_to"
                        maxLength={120}
                        placeholder="Por ejemplo: Jefe de mantenimiento"
                        defaultValue={initialText(vacancy.reportsTo)}
                    />
                </VacancyField>
                <VacancyField
                    id="team_size"
                    label="Personas en el equipo"
                    error={errors['team_size']}
                >
                    <Input
                        id="team_size"
                        name="team_size"
                        type="number"
                        min={1}
                        defaultValue={initialText(vacancy.teamSize)}
                    />
                </VacancyField>
            </div>
            <VacancyCriteria
                criteria={profile.draft.criteria}
                setCriteria={profile.setCriteria}
                errors={errors}
            />
            {aiVacancyId !== null && (
                <AiAdDraft
                    vacancyId={aiVacancyId}
                    onUse={profile.setDescription}
                />
            )}
        </VacancySection>
    );
}
