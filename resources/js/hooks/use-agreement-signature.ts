import { useState } from 'react';
import { keepAnswer } from '@/hooks/use-offline-store';
import { deps, getKey } from '@/hooks/use-worker-entry';
import { signAgreement } from '@/lib/attendance/agreement-signature';
import type { Agreement } from '@/lib/attendance/punch-agreement';
import type { SignFailure } from '@/lib/signatures/sign-document';
import type { StrokeInput } from '@/lib/signature-stroke';

/** Where signing the agreement stands: nothing yet, working, or why it did not end in an acta. */
export type AgreementSignState = 'idle' | 'working' | SignFailure;

/**
 * Signs the agreement read with the stroke (or none) and the key of who marked here, apart from the mark. Signed, the tickets
 * of the answer are kept for the phone's queue; a version no longer current, or a browser that forgot the person, go back to
 * Marcar through `on`.
 */
export function useAgreementSignature(
    urls: { options: string; accept: string },
    on: {
        signed: () => void;
        outdated: (agreement: Agreement) => void;
        forgotten: () => void;
    },
) {
    const [state, setState] = useState<AgreementSignState>('idle');

    const sign = async (version: number, stroke: StrokeInput | null) => {
        if (!('PublicKeyCredential' in window)) {
            setState('unsupported');

            return;
        }

        setState('working');
        const outcome = await signAgreement(
            urls,
            { version, stroke },
            { ...deps(), getKey, onAnswer: keepAnswer },
        );
        setState(outcome.kind === 'failed' ? outcome.reason : 'idle');

        if (outcome.kind === 'accepted') {
            on.signed();
        } else if (outcome.kind === 'outdated') {
            on.outdated(outcome.agreement);
        } else if (outcome.kind === 'forgotten') {
            on.forgotten();
        }
    };

    return { sign, state };
}
