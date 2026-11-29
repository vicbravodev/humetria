import { router } from '@inertiajs/react';
import { ArrowRightLeft, CircleX } from 'lucide-react';
import { useState } from 'react';
import CountTabs from '@/components/humetria/count-tabs';
import type { CardActions } from '@/components/recruitment/application-card';
import PipelineBulkBar from '@/components/recruitment/pipeline-bulk-bar';
import PipelineColumn from '@/components/recruitment/pipeline-column';
import PipelineMoveDialog from '@/components/recruitment/pipeline-move-dialog';
import PipelineRejectDialog from '@/components/recruitment/pipeline-reject-dialog';
import { usePipelineSelection } from '@/hooks/use-pipeline-selection';
import { useScrollEdges } from '@/hooks/use-scroll-edges';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import type { Option } from '@/lib/option-search';
import { boardQuery, moreQuery, moveTargets } from '@/lib/recruitment/pipeline';
import { move } from '@/routes/tenant/recruitment/applications';
import { show } from '@/routes/tenant/recruitment/vacancies';
import type { PipelineCard, PipelineLane, PipelineQuery } from '@/types';

type Dialog = { kind: 'move' | 'reject'; ids: string[] } | null;

type Context = {
    lanes: PipelineLane[];
    query: PipelineQuery;
    chosen: string[];
    toggle: (id: string, on: boolean) => void;
    onMove: (card: PipelineCard, lane: PipelineLane) => void;
    onReject: (card: PipelineCard) => void;
};

/** The menu of a card («Mover a …», «Rechazar con motivo») and its tick: a card that cannot move has neither. */
function cardActions(card: PipelineCard, context: Context): CardActions {
    const targets = moveTargets(context.lanes, card, context.query.view);
    const rejectable = context.query.view === 'active' && targets.length > 0;

    return {
        menu: [
            ...targets.map((lane) => ({
                label: `Mover a ${lane.name}`,
                icon: ArrowRightLeft,
                onSelect: () => context.onMove(card, lane),
            })),
            ...(rejectable
                ? [
                      {
                          label: 'Rechazar con motivo',
                          icon: CircleX,
                          destructive: true,
                          onSelect: () => context.onReject(card),
                      },
                  ]
                : []),
        ],
        chosen: context.chosen.includes(card.id),
        onChoose:
            targets.length > 0 ? (on) => context.toggle(card.id, on) : null,
    };
}

const READ_ONLY: CardActions = { menu: [], chosen: false, onChoose: null };

/**
 * The lanes of the process, side by side and scrolling sideways inside their own box, to the edges of the page and with
 * the side that has more lanes faded; below 768 px, one lane at a time
 * picked by tabs. Whoever reviews candidates chooses cards for the bulk bar and moves or rejects each from its menu.
 */
export default function PipelineBoard({
    vacancyId,
    lanes,
    query,
    review,
}: {
    vacancyId: string;
    lanes: PipelineLane[];
    query: PipelineQuery;
    /** The reasons to reject with, when the person reviews candidates; null when they only see the board. */
    review: { reasons: Option[] } | null;
}) {
    const route = { tenant: useTenantSlug(), vacancy: vacancyId };
    const { chosen, toggle, clear } = usePipelineSelection(lanes);
    const [dialog, setDialog] = useState<Dialog>(null);
    const lanesRef = useScrollEdges<HTMLDivElement>('x');
    const url = (next: Partial<Record<keyof PipelineQuery, string>>) =>
        show.url(route, { query: next });
    const context: Context = {
        lanes,
        query,
        chosen,
        toggle,
        onMove: (card, lane) =>
            router.post(
                move.url(route),
                { application_ids: [card.id], stage_id: lane.id },
                { preserveScroll: true },
            ),
        onReject: (card) => setDialog({ kind: 'reject', ids: [card.id] }),
    };
    const current = query.stage ?? lanes[0]?.id ?? null;

    return (
        <>
            <div className="md:hidden">
                <CountTabs
                    label="Etapas del proceso"
                    tabs={lanes.map((lane) => ({
                        label: lane.name,
                        count: lane.count,
                        active: lane.id === current,
                        href: url(
                            boardQuery({ ...query, stage: lane.id, page: 1 }),
                        ),
                    }))}
                />
            </div>
            {/* Focusable: a keyboard scrolls the lanes sideways even when no card in view has a control. */}
            {/* To the edges of the page, with its own padding: the lanes use the whole width the page has. */}
            <div
                ref={lanesRef}
                role="region"
                tabIndex={0}
                aria-label="Proceso por etapa"
                className="grid snap-x snap-proximity grid-cols-1 items-start gap-4 pb-3 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring md:-mx-10 md:scroll-px-10 md:auto-cols-[minmax(272px,1fr)] md:grid-flow-col md:grid-cols-none md:overflow-x-auto md:scroll-fade-x md:px-10 xl:auto-cols-[minmax(256px,1fr)]"
            >
                {lanes.map((lane) => (
                    <PipelineColumn
                        key={lane.id}
                        lane={lane}
                        current={lane.id === current}
                        more={url(moreQuery(query, lane.id))}
                        hidden={review === null}
                        actionsOf={(card) =>
                            review === null
                                ? READ_ONLY
                                : cardActions(card, context)
                        }
                    />
                ))}
            </div>
            {review !== null && (
                <>
                    <PipelineBulkBar
                        count={chosen.length}
                        rejectable={query.view === 'active'}
                        onClear={clear}
                        onAction={(kind) => setDialog({ kind, ids: chosen })}
                    />
                    <PipelineMoveDialog
                        route={route}
                        ids={dialog?.kind === 'move' ? dialog.ids : []}
                        stages={lanes.filter(
                            (lane) =>
                                lane.type !== 'offer' && lane.type !== 'hired',
                        )}
                        onClose={() => setDialog(null)}
                    />
                    <PipelineRejectDialog
                        route={route}
                        ids={dialog?.kind === 'reject' ? dialog.ids : []}
                        reasons={review.reasons}
                        onClose={() => setDialog(null)}
                    />
                </>
            )}
        </>
    );
}
