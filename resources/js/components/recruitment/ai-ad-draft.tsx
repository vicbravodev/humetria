import { Sparkles } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useAiRequest } from '@/hooks/use-ai-request';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { ad } from '@/routes/tenant/recruitment/vacancies/ai';

/**
 * «Redactar anuncio con IA»: a draft of the description from the saved profile and criteria. RH uses it (it goes into the
 * description, to edit and save as usual) or discards it; nothing is saved by the AI.
 */
export default function AiAdDraft({
    vacancyId,
    onUse,
}: {
    vacancyId: string;
    onUse: (text: string) => void;
}) {
    const tenantSlug = useTenantSlug();
    const { busy, run } = useAiRequest();
    const [draft, setDraft] = useState<string | null>(null);

    const ask = () =>
        run(ad.url({ tenant: tenantSlug, vacancy: vacancyId }), (page) =>
            setDraft(page.flash.adDraft ?? null),
        );

    if (draft === null) {
        return (
            <Button
                type="button"
                variant="ghost"
                disabled={busy}
                className="justify-self-start"
                onClick={ask}
            >
                {busy ? <Spinner /> : <Sparkles aria-hidden />}
                Redactar anuncio con IA
            </Button>
        );
    }

    return (
        <div
            role="region"
            aria-label="Borrador del anuncio"
            className="flex flex-col gap-3 rounded-lg border bg-card p-4"
        >
            <p className="text-sm text-muted-foreground">
                Borrador de la IA. Úsalo como descripción y edítalo, o
                descártalo.
            </p>
            <p className="whitespace-pre-line">{draft}</p>
            <div className="flex flex-wrap gap-2">
                <Button
                    type="button"
                    variant="outline"
                    onClick={() => {
                        onUse(draft);
                        setDraft(null);
                    }}
                >
                    Usar como descripción
                </Button>
                <Button
                    type="button"
                    variant="ghost"
                    onClick={() => setDraft(null)}
                >
                    Descartar
                </Button>
            </div>
        </div>
    );
}
