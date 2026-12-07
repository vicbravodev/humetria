import { router } from '@inertiajs/react';
import { useState } from 'react';
import { deps, getKey } from '@/hooks/use-worker-entry';
import type { SignFailure } from '@/lib/signatures/sign-document';
import { signDocument } from '@/lib/signatures/sign-document';
import type { StrokeInput } from '@/lib/signature-stroke';

/** Where a signature stands: nothing yet, working, or why it did not end in an acta. */
export type SignState = 'idle' | 'working' | SignFailure;

/**
 * Signs the document of the page with the key of whoever is on it: the stroke (or none), the device's prompt, and then the
 * page the server says, which shows the acta. While it works the page says so; when it fails, why.
 */
export function useDocumentSignature(urls: { options: string; store: string }) {
    const [state, setState] = useState<SignState>('idle');

    const sign = async (stroke: StrokeInput | null) => {
        if (!('PublicKeyCredential' in window)) {
            setState('unsupported');

            return;
        }

        setState('working');
        const outcome = await signDocument(
            urls,
            { stroke },
            { ...deps(), getKey },
        );

        if (typeof outcome === 'string') {
            setState(outcome);
        } else {
            router.visit(outcome.redirect, { preserveScroll: false });
        }
    };

    return { sign, state };
}
