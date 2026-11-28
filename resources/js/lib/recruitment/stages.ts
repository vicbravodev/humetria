import type { RecruitmentStage } from '@/types';

/** The list with the stage at `index` moved one place up (-1) or down (+1); unchanged at either end. */
export function moveStage(
    stages: RecruitmentStage[],
    index: number,
    step: -1 | 1,
): RecruitmentStage[] {
    const target = index + step;
    const moving = stages[index];
    const other = stages[target];

    if (moving === undefined || other === undefined) {
        return stages;
    }

    const next = [...stages];
    next[index] = other;
    next[target] = moving;

    return next;
}

/** A new interview stage, just before the last one (the hiring stays last). */
export function addStage(stages: RecruitmentStage[]): RecruitmentStage[] {
    const at = Math.max(stages.length - 1, 0);

    return [
        ...stages.slice(0, at),
        { name: '', type: 'interview', notifyCandidate: false },
        ...stages.slice(at),
    ];
}

/** The list with one stage changed. */
export function changeStage(
    stages: RecruitmentStage[],
    index: number,
    change: Partial<RecruitmentStage>,
): RecruitmentStage[] {
    return stages.map((stage, at) =>
        at === index ? { ...stage, ...change } : stage,
    );
}

/** The list without the stage at `index`. */
export function removeStage(
    stages: RecruitmentStage[],
    index: number,
): RecruitmentStage[] {
    return stages.filter((_, at) => at !== index);
}

/** The postulación and the contratación are fixed: one each, first and last. */
export function fixedStage(stage: RecruitmentStage): boolean {
    return stage.type === 'applied' || stage.type === 'hired';
}
