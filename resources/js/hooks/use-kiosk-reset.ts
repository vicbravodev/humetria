import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';

/**
 * The survey again, blank and from the server (a closed application reads as closed), in place of this history entry.
 * Without a network the screen stays as it is: the next touch or countdown asks again.
 */
export function reopenKiosk(url: string): void {
    router.visit(url, {
        replace: true,
        preserveState: false,
        onNetworkError: () => false,
    });
}

/**
 * A tablet's survey started over when left half answered: blank on the screen at once (a new `key` mounts it again, so its
 * answers are gone even without a network), then asked again from the server.
 */
export function useKioskRound(url: string) {
    const [key, setKey] = useState(0);

    return {
        key,
        discard: () => {
            setKey((round) => round + 1);
            reopenKiosk(url);
        },
    };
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
