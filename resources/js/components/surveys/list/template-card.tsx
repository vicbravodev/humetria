import { router } from '@inertiajs/react';
import { useState } from 'react';
import IconTile from '@/components/humetria/icon-tile';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { modeLabel } from '@/lib/surveys/list-text';
import { templateBlurb } from '@/lib/surveys/templates';
import { store } from '@/routes/tenant/surveys';
import type { SurveyTemplate } from '@/types';

/** A template of Humetria: using it makes a survey of the company's own, with its questions, to edit before launching. */
export default function TemplateCard({
    template,
    canManage,
}: {
    template: SurveyTemplate;
    canManage: boolean;
}) {
    const tenantSlug = useTenantSlug();
    const { icon, description } = templateBlurb(template.key);
    // Busy while it goes: a double click would make two surveys.
    const [busy, setBusy] = useState(false);

    return (
        <article className="flex flex-col gap-3 card p-5">
            <IconTile icon={icon} />
            <div className="flex flex-col gap-1">
                <h3 className="text-card-title">{template.name}</h3>
                <p className="text-sm text-muted-foreground">{description}</p>
            </div>
            <div className="flex flex-wrap items-center gap-2 text-sm text-muted-foreground">
                <Badge variant="outline">{modeLabel(template.mode)}</Badge>
                <span>
                    {template.questions === 1
                        ? '1 pregunta'
                        : `${template.questions} preguntas`}
                </span>
            </div>
            {canManage && (
                <div className="flex flex-1 items-end">
                    <Button
                        variant="outline"
                        size="sm"
                        aria-label={`Usar la plantilla ${template.name}`}
                        loading={busy}
                        onClick={() =>
                            router.post(
                                store.url(tenantSlug),
                                {
                                    name: template.name,
                                    mode: template.mode,
                                    template: template.key,
                                },
                                {
                                    onStart: () => setBusy(true),
                                    onFinish: () => setBusy(false),
                                },
                            )
                        }
                    >
                        Usar plantilla
                    </Button>
                </div>
            )}
        </article>
    );
}
