import { Link } from '@inertiajs/react';
import ApplicationCard from '@/components/recruitment/application-card';
import type { CardActions } from '@/components/recruitment/application-card';
import { Button } from '@/components/ui/button';
import { cn } from '@/lib/utils';
import type { PipelineCard, PipelineLane } from '@/types';

/**
 * A stage as a gray lane: its name and how many it holds, its cards, and «Ver N más» for the next five. Below 768 px only
 * the lane in focus shows; the tabs above pick it.
 */
export default function PipelineColumn({
    lane,
    current,
    more,
    actionsOf,
    hidden,
}: {
    lane: PipelineLane;
    current: boolean;
    /** Where «Ver N más» goes. */
    more: string;
    actionsOf: (card: PipelineCard) => CardActions;
    /** Whoever does not review candidates sees how many, never who. */
    hidden: boolean;
}) {
    return (
        <section
            aria-labelledby={`lane-${lane.id}`}
            className={cn(
                'flex min-w-0 snap-start flex-col gap-3 rounded-2xl bg-muted p-3',
                !current && 'max-md:hidden',
            )}
        >
            <h2
                id={`lane-${lane.id}`}
                className="flex items-center justify-between gap-2 px-1 pt-0.5 pb-1"
            >
                <span className="text-sm font-semibold">{lane.name}</span>
                <span className="rounded-full border bg-card px-2 py-px text-xs font-semibold text-muted-foreground tabular-nums">
                    {lane.count}
                </span>
            </h2>
            {lane.cards.length === 0 ? (
                <p className="px-1 pb-1 text-sm text-muted-foreground">
                    {hidden && lane.count > 0
                        ? 'Solo quien revisa candidatos ve quiénes son.'
                        : 'Nadie en esta etapa.'}
                </p>
            ) : (
                lane.cards.map((card) => (
                    <ApplicationCard
                        key={card.id}
                        card={card}
                        laneType={lane.type}
                        actions={actionsOf(card)}
                    />
                ))
            )}
            {lane.more > 0 && (
                <Button asChild variant="ghost" size="sm">
                    <Link href={more} preserveScroll preserveState>
                        Ver {lane.more} más
                    </Link>
                </Button>
            )}
        </section>
    );
}
