import { router } from '@inertiajs/react';
import { useState } from 'react';
import { deps, getKey } from '@/hooks/use-worker-entry';
import type { EntryFailure } from '@/lib/worker-access/entry';
import { enterWithKey } from '@/lib/worker-access/entry';

/**
 * The person signs the acknowledgement of their contract with their key: a challenge for their file, the signature, and the
 * SHA-256 of the text they read. Then the page goes where the server says (it tells them if the contract changed meanwhile).
 */
export function useContractAcknowledgement(sheet: {
    optionsUrl: string;
    acknowledgeUrl: string;
    sha256: string | null;
}) {
    const [working, setWorking] = useState(false);
    const [failure, setFailure] = useState<EntryFailure | null>(null);

    const sign = async () => {
        if (!('PublicKeyCredential' in window)) {
            setFailure('unsupported');

            return;
        }

        setWorking(true);
        setFailure(null);
        const outcome = await enterWithKey(
            { optionsUrl: sheet.optionsUrl, enterUrl: sheet.acknowledgeUrl },
            { ...deps(), getKey },
            { sha256: sheet.sha256 },
        );
        setWorking(false);

        if (typeof outcome === 'string') {
            setFailure(outcome);
        } else {
            router.visit(outcome.redirect, { preserveScroll: true });
        }
    };

    return { working, failure, sign };
}
