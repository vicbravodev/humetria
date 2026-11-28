import { Sparkles } from 'lucide-react';
import { useState } from 'react';
import Notice from '@/components/humetria/notice';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useAiRequest } from '@/hooks/use-ai-request';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { opportunities } from '@/routes/tenant/recruitment/vacancies/ai';

/**
 * «Áreas de oportunidad» of a closed vacancy: where its process got stuck and which criterion nobody evaluated, read by the
 * AI from counts only (never a person nor a note). Nothing is saved.
 */
export default function AiOpportunities({ vacancyId }: { vacancyId: string }) {
    const tenantSlug = useTenantSlug();
    const { busy, run } = useAiRequest();
    const [found, setFound] = useState<string[] | null>(null);

    return (
        <section
            aria-labelledby="ai-opportunities"
            className="flex flex-col gap-3"
        >
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div className="flex flex-col gap-1">
                    <h2
                        id="ai-opportunities"
                        className="text-xl leading-7 font-semibold"
                    >
                        Áreas de oportunidad
                    </h2>
                    <p className="text-sm text-muted-foreground">
                        Dónde se atoró el proceso y qué criterio nadie evaluó,
                        con los conteos de la vacante.
                    </p>
                </div>
                <Button
                    type="button"
                    variant="outline"
                    disabled={busy}
                    onClick={() =>
                        run(
                            opportunities.url({
                                tenant: tenantSlug,
                                vacancy: vacancyId,
                            }),
                            (page) => setFound(page.flash.opportunities ?? []),
                        )
                    }
                >
                    {busy ? <Spinner /> : <Sparkles aria-hidden />}
                    Buscar con IA
                </Button>
            </div>
            {found !== null && found.length === 0 && (
                <p className="text-sm text-muted-foreground">
                    La IA no encontró nada que señalar.
                </p>
            )}
            {found?.map((finding) => (
                <Notice key={finding}>{finding}</Notice>
            ))}
        </section>
    );
}
