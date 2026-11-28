import { Sparkles } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useAiRequest } from '@/hooks/use-ai-request';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { assess } from '@/routes/tenant/recruitment/applications';
import type { ProfileAiAssess } from '@/types';

const WHY_NOT: Record<Exclude<ProfileAiAssess, 'ready'>, string> = {
    off: 'La IA está apagada para esta vacante o para la empresa.',
    opposed: 'Se opuso a la evaluación con IA: su CV no se evalúa.',
    notice: 'La IA espera a que la persona reciba por correo el aviso de privacidad que la menciona; sin correo, no se evalúa con IA.',
    unreadable: 'El CV no tiene texto legible: la IA no lo puede evaluar.',
};

/** «Evaluar con IA» (or «Evaluar de nuevo»), pressed by RH, never on its own; when it may not run, why. */
export default function AiAssessButton({
    applicationId,
    state,
    again,
}: {
    applicationId: string;
    state: ProfileAiAssess;
    again: boolean;
}) {
    const tenantSlug = useTenantSlug();
    const { busy, run } = useAiRequest();

    if (state !== 'ready') {
        return (
            <p className="text-sm text-muted-foreground">{WHY_NOT[state]}</p>
        );
    }

    return (
        <Button
            type="button"
            variant={again ? 'ghost' : 'outline'}
            disabled={busy}
            className="self-start"
            onClick={() =>
                run(
                    assess.url({
                        tenant: tenantSlug,
                        application: applicationId,
                    }),
                )
            }
        >
            {busy ? <Spinner /> : <Sparkles aria-hidden />}
            {again ? 'Evaluar de nuevo' : 'Evaluar con IA'}
        </Button>
    );
}
