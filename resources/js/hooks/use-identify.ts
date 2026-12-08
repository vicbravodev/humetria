import { router } from '@inertiajs/react';
import { useState } from 'react';
import { deps, getKey } from '@/hooks/use-worker-entry';
import { enterWithKey } from '@/lib/worker-access/entry';
import type { EntryFailure } from '@/lib/worker-access/entry';

/**
 * «Identificarme» on Marcar: the entrance with the key of today, then Marcar again at its own address, with the code it opened
 * with (where the entrance would send the person is not Marcar's). A visit, not a reload: the page starts over with the person,
 * and with the agreement to sign first when it is missing.
 */
export function useIdentify(urls: { optionsUrl: string; enterUrl: string }) {
    const [working, setWorking] = useState(false);
    const [failure, setFailure] = useState<EntryFailure | null>(null);

    const identify = async () => {
        if (!('PublicKeyCredential' in window)) {
            setFailure('unsupported');

            return;
        }

        setWorking(true);
        setFailure(null);
        const outcome = await enterWithKey(urls, { ...deps(), getKey });

        if (typeof outcome === 'string') {
            setWorking(false);
            setFailure(outcome);
        } else {
            // A visit that fails (no network, an error page) leaves the button usable to try again.
            router.visit(window.location.href, {
                onFinish: () => setWorking(false),
            });
        }
    };

    return { working, failure, identify };
}
