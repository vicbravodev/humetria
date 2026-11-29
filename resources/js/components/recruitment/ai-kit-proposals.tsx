import { Sparkles } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useAiRequest } from '@/hooks/use-ai-request';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { questions } from '@/routes/tenant/recruitment/vacancies/ai';
import type { KitQuestion } from '@/types';

/**
 * «Proponer preguntas con IA»: a question per saved criterion with its four anchors, added to the kit being edited for
 * RH to keep, change or remove. Nothing is saved until «Guardar kit».
 */
export default function AiKitProposals({
    vacancyId,
    onProposed,
}: {
    vacancyId: string;
    onProposed: (proposed: KitQuestion[]) => void;
}) {
    const tenantSlug = useTenantSlug();
    const { busy, run } = useAiRequest();

    return (
        <Button
            type="button"
            variant="ghost"
            disabled={busy}
            className="justify-self-start"
            onClick={() =>
                run(
                    questions.url({ tenant: tenantSlug, vacancy: vacancyId }),
                    (page) => onProposed(page.flash.kitProposals ?? []),
                )
            }
        >
            {busy ? <Spinner /> : <Sparkles aria-hidden />}
            Proponer preguntas con IA
        </Button>
    );
}
