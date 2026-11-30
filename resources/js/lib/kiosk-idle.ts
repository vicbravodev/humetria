/** Two minutes without a touch on a survey someone started: the tablet asks whether they are still answering. */
export const KIOSK_IDLE_ASK_MS = 120_000;

/** Thirty seconds more with no answer: what was answered is discarded and the survey starts over, blank. */
export const KIOSK_IDLE_DISCARD_MS = 30_000;

export type KioskIdleStage = 'active' | 'asking' | 'discard';

/**
 * Where a tablet stands after `idleMs` without a touch. A survey nobody started holds nothing to discard, so it waits as it
 * is. It never moves the survey on nor sends it: it only asks, then clears.
 */
export function kioskIdleStage(
    started: boolean,
    idleMs: number,
): KioskIdleStage {
    if (!started || idleMs < KIOSK_IDLE_ASK_MS) {
        return 'active';
    }

    return idleMs < KIOSK_IDLE_ASK_MS + KIOSK_IDLE_DISCARD_MS
        ? 'asking'
        : 'discard';
}
