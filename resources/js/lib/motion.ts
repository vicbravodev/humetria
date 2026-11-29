/**
 * The named springs of Motion (design system, «Movimiento»); no other file writes one (MotionGrammarTest).
 *
 * GLIDE: what travels between two places (the chip under a tab, the underline of a section): 350 ms at most, no bounce.
 */
export const GLIDE = { type: 'spring', duration: 0.35, bounce: 0 } as const;

/**
 * COUNT: a figure counting to its value (a KPI as a board opens, a cost as you change its scenario). A tween, not a spring, so
 * it ends on time: 600 ms at most, on the ease-out of the theme (--ease-out).
 */
export const COUNT = { duration: 0.6, ease: [0.23, 1, 0.32, 1] } as const;

/** Where a figure counts from: the one it showed, or, as it opens, 70 % of its value (a 0 would read as a real figure). */
export function countFrom(shown: number | null, target: number): number {
    return shown ?? Math.round(target * 0.7);
}

/** Something that arrives in a list fades in on the ease-out of the theme (200 ms); its neighbors make room on GLIDE. */
export const ARRIVE = { duration: 0.2, ease: COUNT.ease } as const;

/** Something that leaves a list fades out faster than it came (150 ms), then its neighbors close the gap. */
export const LEAVE = { duration: 0.15, ease: COUNT.ease } as const;
