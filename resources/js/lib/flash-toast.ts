import type { FlashToast } from '@/types/ui';

/** How long a reversible notice waits for its «Deshacer»: long enough to reach it with the keyboard. */
export const UNDO_DURATION = 8000;

/**
 * What sonner needs to show a notice of the server: nothing more by default; a reversible action (`undo`, the address the
 * server built) gets its «Deshacer» button and stays a while, instead of asking before (DESIGN.md, «Deshacer»).
 */
export function flashToastOptions(
    data: FlashToast,
    undo: (url: string) => void,
):
    | { duration: number; action: { label: string; onClick: () => void } }
    | undefined {
    const url = data.undo;

    if (url === undefined) {
        return undefined;
    }

    return {
        duration: UNDO_DURATION,
        action: { label: 'Deshacer', onClick: () => undo(url) },
    };
}

/**
 * Whether the server refused what a form sent and said why in an error notice (a decision on one's own record of attendance,
 * criterio 5.4): the form stays open, with what was written, while the notice says why.
 */
export function refused(flash: { toast?: FlashToast } | undefined): boolean {
    return flash?.toast?.type === 'error';
}

/**
 * Closes a form once the server accepted it, then does what else follows; refused with its reason in a notice, it stays
 * open with what was written.
 */
export function closeOnAccept(
    flash: { toast?: FlashToast } | undefined,
    onOpenChange: (open: boolean) => void,
    then?: () => void,
): void {
    if (!refused(flash)) {
        onOpenChange(false);
        then?.();
    }
}
