import type { PendingCount } from '@/types/pending';

/** The last count of Pendientes that arrived, and of which company. */
export type HeldPending = { tenant: string; count: number | null };

/**
 * What the menu shows of Pendientes. The count arrives after each page (a deferred prop), so while it is on its way the
 * menu keeps the last one of the same company instead of hiding the entry and bringing it back on every visit; before the
 * first arrives, in another company or outside one it holds nothing, so whoever has no inbox never sees the entry flash.
 */
export function heldPending(
    loaded: PendingCount | null | undefined,
    tenant: string | null,
    held: HeldPending | null,
): HeldPending | null {
    if (tenant === null) {
        return null;
    }

    if (loaded !== undefined) {
        return { tenant, count: loaded === null ? null : loaded.count };
    }

    return held !== null && held.tenant === tenant ? held : null;
}
