/** What the person reads when a change they saw at once did not stick (Inertia already put the page back as it was). */
export const REVERTED = 'No se pudo guardar el cambio: quedó como estaba.';

/**
 * The callbacks of an optimistic visit (`optimistic`): Inertia reverts the props by itself when the server refuses or the
 * request never arrives; these say so in a notice, in place of the error page. Validation errors come back as usual.
 */
export function revertWithNotice(notify: (message: string) => void): {
    onHttpException: () => false;
    onNetworkError: () => false;
} {
    const fail = (): false => {
        notify(REVERTED);

        return false;
    };

    return { onHttpException: fail, onNetworkError: fail };
}
