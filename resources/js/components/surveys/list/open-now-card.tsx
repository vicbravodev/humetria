import { Link } from '@inertiajs/react';
import ProgressBar from '@/components/humetria/progress-bar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { openNowNote } from '@/lib/surveys/application-text';
import { entryLabel } from '@/lib/surveys/detail-text';
import { modeLabel } from '@/lib/surveys/list-text';
import { show } from '@/routes/tenant/surveys/applications';
import type { OpenNowCard as Card } from '@/types';

/** One application of «Abiertas ahora»: how many answered (by roster, against who was invited) and when it closes. */
export default function OpenNowCard({ card }: { card: Card }) {
    const tenantSlug = useTenantSlug();
    const answered = `${card.answered} de ${card.invited ?? 0} contestaron`;

    return (
        <article className="flex flex-col card">
            <div className="flex flex-col gap-4 p-5">
                <div className="flex items-start justify-between gap-3">
                    <div className="flex min-w-0 flex-col gap-1">
                        <h3 className="text-lg font-semibold">{card.name}</h3>
                        <p className="text-sm text-muted-foreground">
                            {card.survey} · {modeLabel(card.mode)} ·{' '}
                            {entryLabel(card.entry)}
                        </p>
                    </div>
                    <Badge variant="success">Abierta</Badge>
                </div>
                {card.invited === null ? (
                    <div className="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                        <span className="text-3xl font-semibold tabular-nums">
                            {card.answered}
                        </span>
                        <span className="text-muted-foreground">
                            {card.answered === 1 ? 'respuesta' : 'respuestas'}{' '}
                            por enlace abierto
                        </span>
                    </div>
                ) : (
                    <div className="flex flex-col gap-2">
                        <p>
                            <span className="text-3xl font-semibold tabular-nums">
                                {card.answered}
                            </span>{' '}
                            <span className="text-muted-foreground">
                                de {card.invited} contestaron
                            </span>
                        </p>
                        <ProgressBar
                            value={card.answered}
                            max={card.invited}
                            label={answered}
                        />
                    </div>
                )}
                <p className="text-sm text-muted-foreground">
                    {openNowNote(card)}
                </p>
            </div>
            <div className="mt-auto flex flex-wrap items-center gap-2 border-t px-5 py-3">
                <Button size="sm" asChild>
                    <Link href={show.url([tenantSlug, card.surveyId, card.id])}>
                        Ver aplicación
                    </Link>
                </Button>
            </div>
        </article>
    );
}
