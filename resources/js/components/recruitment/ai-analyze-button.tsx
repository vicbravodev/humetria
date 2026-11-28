import { Sparkles } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useAiRequest } from '@/hooks/use-ai-request';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { analysis } from '@/routes/tenant/recruitment/vacancies/ai';

/** «Analizar vacante»: the AI reads the vacancy as it is saved and the page shows what it found. */
export default function AiAnalyzeButton({ vacancyId }: { vacancyId: string }) {
    const tenantSlug = useTenantSlug();
    const { busy, run } = useAiRequest();

    return (
        <Button
            type="button"
            variant="outline"
            disabled={busy}
            className="max-sm:h-11 max-sm:flex-1"
            onClick={() =>
                run(analysis.url({ tenant: tenantSlug, vacancy: vacancyId }))
            }
        >
            {busy ? <Spinner /> : <Sparkles aria-hidden />}
            Analizar vacante
        </Button>
    );
}
