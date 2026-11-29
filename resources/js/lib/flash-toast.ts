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
