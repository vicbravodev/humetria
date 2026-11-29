/** What the person reads when a change they saw at once did not stick (Inertia already put the page back as it was). */
export const REVERTED = 'No se pudo guardar el cambio: quedó como estaba.';

/**
 * The callbacks of an optimistic visit (`optimistic`): Inertia reverts the props by itself when the request fails; these say
 * so in a notice. What they catch is a request that never arrives (`onNetworkError`) or a refusal that is not a page of the
 * app; a refusal the server renders as its error page (403, 404, 500 here) still shows that page. Validation errors come back
 * as usual.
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
