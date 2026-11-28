import FormSheet from '@/components/humetria/form-sheet';
import ScorecardForm from '@/components/recruitment/scorecard-form';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { store } from '@/routes/tenant/recruitment/applications/scorecards';
import type { ProfileEvaluation } from '@/types';

/** «Dar mi evaluación» of a member of the panel who interviewed: sent once, and only then the others' show. */
export default function CandidateScorecardSheet({
    evaluation,
    open,
    onOpenChange,
}: {
    evaluation: ProfileEvaluation;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const tenantSlug = useTenantSlug();

    return (
        <FormSheet
            open={open}
            onOpenChange={onOpenChange}
            title="Tu evaluación"
            description={`${evaluation.title}. Califica lo que viste en la entrevista. Verás las evaluaciones de los demás cuando mandes la tuya; ya enviada, no se cambia.`}
            form={store.form({
                tenant: tenantSlug,
                interview: evaluation.interviewId,
            })}
            submit="Enviar mi evaluación"
        >
            {(errors) => (
                <ScorecardForm
                    questions={evaluation.questions}
                    errors={errors}
                    formal={false}
                />
            )}
        </FormSheet>
    );
}
