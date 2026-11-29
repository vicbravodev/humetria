import type {
    PipelineCard,
    PipelineLane,
    PipelineQuery,
    PipelineView,
    RecruitmentStageType,
} from '@/types';

export const PIPELINE_VIEWS: { view: PipelineView; label: string }[] = [
    { view: 'active', label: 'En proceso' },
    { view: 'rejected', label: 'Rechazadas' },
    { view: 'withdrawn', label: 'Retiradas' },
];

/** The stages no one moves an application into by hand: the offer brings it there, and hiring. */
const RESERVED: RecruitmentStageType[] = ['offer', 'hired'];

/** The address of the board, without what is the default. */
export function boardQuery(
    query: PipelineQuery,
): Partial<Record<keyof PipelineQuery, string>> {
    return {
        ...(query.view === 'active' ? {} : { view: query.view }),
        ...(query.q === '' ? {} : { q: query.q }),
        ...(query.knockout ? { knockout: '1' } : {}),
        ...(query.stage === null ? {} : { stage: query.stage }),
        ...(query.page > 1 ? { page: String(query.page) } : {}),
    };
}

/** «Ver N más» of a lane: one more page if it is the lane in focus, its second page if not. */
export function moreQuery(
    query: PipelineQuery,
    laneId: string,
): Partial<Record<keyof PipelineQuery, string>> {
    return boardQuery({
        ...query,
        stage: laneId,
        page: (query.stage === laneId ? query.page : 1) + 1,
    });
}

/** «Hace 6 días» in the first stage; «En etapa 3 días» in the others. */
export function ageText(
    card: PipelineCard,
    laneType: RecruitmentStageType,
): string {
    const days = card.days === 1 ? '1 día' : `${card.days} días`;

    if (laneType === 'applied') {
        return card.days <= 0 ? 'Hoy' : `Hace ${days}`;
    }

    return card.days <= 0 ? 'En etapa desde hoy' : `En etapa ${days}`;
}

/**
 * Where a card can go: any stage but the offer and the hire, and not the one it is in, while it is in process; a rejected
 * one comes back to the process in any of them. A withdrawn or hired one does not move.
 */
export function moveTargets(
    lanes: PipelineLane[],
    card: PipelineCard,
    view: PipelineView,
): PipelineLane[] {
    const current = lanes.find((lane) => lane.id === card.stageId);

    if (view === 'withdrawn' || current?.type === 'hired') {
        return [];
    }

    return lanes.filter(
        (lane) =>
            !RESERVED.includes(lane.type) &&
            (view === 'rejected' || lane.id !== card.stageId),
    );
}

/** «4 postulaciones no cumplen un requisito indispensable.» */
export function knockoutText(count: number): string {
    return count === 1
        ? '1 postulación no cumple un requisito indispensable.'
        : `${count} postulaciones no cumplen un requisito indispensable.`;
}

/** «Su respuesta a «¿Cuenta con DC-3?» las descarta.», from the questions alone: never from what anyone answered. */
export function knockoutReason(questions: string[]): string {
    if (questions.length === 0) {
        return '';
    }

    return `Su respuesta a ${questions.map((question) => `«${question}»`).join(' o a ')} las descarta.`;
}
