import type { PendingCount } from '@/types/pending';

/** Whose count it is: the person signed in and the company of the page. */
export type PendingOwner = { user: number; tenant: string };

/** The last count of Pendientes that arrived, and whose it is. */
export type HeldPending = PendingOwner & { count: number | null };

/**
 * What the menu shows of Pendientes. The count arrives after each page (a deferred prop), so while it is on its way the
 * menu keeps the last one of the same person in the same company instead of hiding the entry and bringing it back on every
 * visit; before the first arrives, for another person or company, or outside one it holds nothing, so whoever has no inbox
 * never sees the entry flash and nobody sees a count that is not theirs.
 */
export function heldPending(
    loaded: PendingCount | null | undefined,
    owner: PendingOwner | null,
    held: HeldPending | null,
): HeldPending | null {
    if (owner === null) {
        return null;
    }

    if (loaded !== undefined) {
        return { ...owner, count: loaded === null ? null : loaded.count };
    }

    return held !== null &&
        held.user === owner.user &&
        held.tenant === owner.tenant
        ? held
        : null;
}
