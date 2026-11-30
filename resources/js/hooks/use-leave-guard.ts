import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

/**
 * A page holding changes not saved asks before it is left (the survey builder): a visit to another page waits for
 * «Descartar» in the app's own question (`leaving`), and a reload or closing the tab gets the browser's. Its own saves
 * (not a GET) and what they lead to pass. Going back in the browser's history is not asked.
 */
export function useLeaveGuard(changed: boolean) {
    const [leaving, setLeaving] = useState<string | null>(null);
    const allowed = useRef(false);

    useEffect(() => {
        if (!changed) {
            return;
        }
        const stop = router.on('before', (event) => {
            const visit = event.detail.visit;
            if (
                visit.method !== 'get' ||
                visit.prefetch ||
                visit.async ||
                allowed.current
            ) {
                return;
            }
            setLeaving(visit.url.href);

            return false;
        });
        const unload = (event: BeforeUnloadEvent) => event.preventDefault();
        window.addEventListener('beforeunload', unload);

        return () => {
            stop();
            window.removeEventListener('beforeunload', unload);
        };
    }, [changed]);

    return {
        leaving: leaving !== null,
        stay: () => setLeaving(null),
        leave: () => {
            if (leaving !== null) {
                allowed.current = true;
                router.visit(leaving);
            }
        },
    };
}
