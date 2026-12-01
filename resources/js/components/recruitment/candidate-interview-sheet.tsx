import ConfirmDialog from '@/components/humetria/confirm-dialog';
import FormSheet from '@/components/humetria/form-sheet';
import CandidateInterviewFields from '@/components/recruitment/candidate-interview-fields';
import CandidateInterviewTeam from '@/components/recruitment/candidate-interview-team';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import {
    cancel,
    store,
    update,
} from '@/routes/tenant/recruitment/applications/interviews';
import type { ProfileInterview, ProfileScheduling } from '@/types';

/**
 * «Agendar entrevista» for the application in focus (its stage, who interviews, when and where), or «Cambiar fecha» of
 * one already set (when and where only), which may also be cancelled. Saving sends everyone the invitation with its .ics;
 * cancelling, the .ics that takes it off their calendar.
 */
export default function CandidateInterviewSheet({
    applicationId,
    scheduling,
    interview,
    open,
    onOpenChange,
}: {
    applicationId: string;
    scheduling: ProfileScheduling;
    interview: ProfileInterview | null;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const tenantSlug = useTenantSlug();

    return (
        <FormSheet
            open={open}
            onOpenChange={onOpenChange}
            title={
                interview === null
                    ? 'Agendar entrevista'
                    : 'Cambiar fecha de la entrevista'
            }
            description={
                interview === null
                    ? 'La persona candidata y quienes entrevistan reciben la invitación para su calendario.'
                    : 'Todos reciben la invitación nueva; reemplaza la anterior en su calendario.'
            }
            form={
                interview === null
                    ? store.form({
                          tenant: tenantSlug,
                          application: applicationId,
                      })
                    : update.form({
                          tenant: tenantSlug,
                          interview: interview.id,
                      })
            }
            submit={
                interview === null ? 'Agendar y enviar' : 'Cambiar y enviar'
            }
        >
            {(errors) => (
                <>
                    {interview === null && (
                        <CandidateInterviewTeam
                            scheduling={scheduling}
                            errors={errors}
                        />
                    )}
                    <CandidateInterviewFields
                        interview={interview}
                        errors={errors}
                    />
                    {interview !== null && (
                        <ConfirmDialog
                            trigger={
                                <Button
                                    type="button"
                                    variant="ghost"
                                    className="self-start text-destructive hover:text-destructive max-sm:h-11"
                                >
                                    Cancelar entrevista
                                </Button>
                            }
                            title="¿Cancelar la entrevista?"
                            description="Avisamos a la persona candidata por correo y WhatsApp, y a quienes entrevistan por correo; la entrevista sale de su calendario. Para verla de nuevo, agenda otra."
                            confirmLabel="Cancelar entrevista"
                            dismissLabel="Volver"
                            form={cancel.form({
                                tenant: tenantSlug,
                                interview: interview.id,
                            })}
                        />
                    )}
                </>
            )}
        </FormSheet>
    );
}
