import FormSheet from '@/components/humetria/form-sheet';
import InterviewKitQuestions from '@/components/recruitment/interview-kit-questions';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import type { Option } from '@/lib/option-search';
import { update } from '@/routes/tenant/recruitment/vacancies/kits';
import type { InterviewKitStage } from '@/types';

/**
 * The kit of one interview stage: its questions in the order they are asked, each with the criterion it scores and the
 * anchors of its four levels (a new one starts with those of the platform). Saving sends the whole kit.
 */
export default function InterviewKitSheet({
    vacancyId,
    kit,
    criteria,
    defaultAnchors,
    aiVacancyId,
    onClose,
}: {
    vacancyId: string;
    kit: InterviewKitStage | null;
    criteria: Option[];
    defaultAnchors: string[];
    aiVacancyId: string | null;
    onClose: () => void;
}) {
    const tenantSlug = useTenantSlug();

    return (
        <FormSheet
            open={kit !== null}
            onOpenChange={(open) => !open && onClose()}
            title={kit === null ? 'Kit de entrevista' : `Kit de ${kit.stage}`}
            description="Cada pregunta evalúa un criterio del perfil. Quien entrevista califica de 1 a 4 con lo que dice cada nivel."
            form={update.form({
                tenant: tenantSlug,
                vacancy: vacancyId,
                stage: kit?.stageId ?? '',
            })}
            submit="Guardar kit"
        >
            {(errors) =>
                kit !== null && (
                    <InterviewKitQuestions
                        key={kit.stageId}
                        initial={kit.questions}
                        criteria={criteria}
                        defaultAnchors={defaultAnchors}
                        aiVacancyId={aiVacancyId}
                        errors={errors}
                    />
                )
            }
        </FormSheet>
    );
}
