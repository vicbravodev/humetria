import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';

/** The survey again, blank and from the server (a closed application reads as closed), in place of this history entry. */
export function reopenKiosk(url: string): void {
    router.visit(url, { replace: true, preserveState: false });
}

/**
 * The countdown of a tablet's thanks: after `seconds`, or at once with `restart`, it opens the survey again. It replaces the
 * entry in the browser's history, so «Atrás» never leads to the person before.
 */
export function useKioskReset(url: string, seconds: number) {
    const [left, setLeft] = useState(seconds);

    useEffect(() => {
        if (left <= 0) {
            reopenKiosk(url);

            return;
        }
        const tick = window.setTimeout(() => setLeft(left - 1), 1000);

        return () => window.clearTimeout(tick);
    }, [left, url]);

    return { left, restart: () => reopenKiosk(url) };
}
