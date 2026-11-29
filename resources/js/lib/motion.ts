/**
 * The named springs of Motion (design system, «Movimiento»); no other file writes one (MotionGrammarTest).
 *
 * GLIDE: what travels between two places (the chip under a tab, the underline of a section): 350 ms at most, no bounce.
 */
export const GLIDE = { type: 'spring', duration: 0.35, bounce: 0 } as const;

/** SETTLE: a figure moving to its new value; overdamped on purpose, so it never shows a number past it. */
export const SETTLE = { type: 'spring', stiffness: 120, damping: 30 } as const;
