import { agreementOf } from '@/lib/attendance/punch-agreement';
import type { Agreement } from '@/lib/attendance/punch-agreement';
import type { SignDeps, SignFailure } from '@/lib/signatures/sign-document';
import type { StrokeInput } from '@/lib/signature-stroke';
import { assertionPayload, requestOptions } from '@/lib/webauthn';
import {
    answerFailure,
    postJson,
    promptFailure,
} from '@/lib/worker-access/http';

/**
 * How signing the agreement ended: accepted (now or before), a version no longer current (with the one to read), the browser
 * no longer remembers who marked here (back to Marcar), or why it did not end in an acta.
 */
export type AgreementSigned =
    | { kind: 'accepted' }
    | { kind: 'outdated'; agreement: Agreement }
    | { kind: 'forgotten' }
    | { kind: 'failed'; reason: SignFailure };

export type AgreementDeps = SignDeps & {
    /** Keeps what an answer the key earned brings for the phone's queue (tickets, context). */
    onAnswer: (json: unknown) => void;
};

type Begun = { pending: string; options: PublicKeyCredentialRequestOptions };

const ACCEPTED: AgreementSigned = { kind: 'accepted' };

function failed(reason: SignFailure): AgreementSigned {
    return { kind: 'failed', reason };
}

/** A 409 brings the current version to read; anything else that is not 2xx is a failure (404: nobody remembered here). */
async function refusal(
    response: Response,
    notFound: AgreementSigned,
): Promise<AgreementSigned> {
    if (response.status === 409) {
        const agreement = agreementOf(await response.json());

        return agreement === null
            ? failed('failed')
            : { kind: 'outdated', agreement };
    }

    if (response.status === 404) {
        return notFound;
    }

    return failed(
        response.status === 422 ? 'invalid' : answerFailure(response.status),
    );
}

/** The signature begun, or how it ended already: accepted before, or refused. */
async function begin(
    url: string,
    body: { version: number; stroke: StrokeInput | null },
    deps: AgreementDeps,
): Promise<Begun | AgreementSigned> {
    const response = await postJson(url, body, deps);

    if (!response.ok) {
        return refusal(response, { kind: 'forgotten' });
    }

    const json: unknown = await response.json();

    if (typeof json !== 'object' || json === null) {
        return failed('failed');
    }

    if ('accepted' in json && json.accepted === true) {
        return ACCEPTED;
    }

    const pending = 'pending' in json ? json.pending : null;
    const options = 'options' in json ? requestOptions(json.options) : null;

    return typeof pending === 'string' && options !== null
        ? { pending, options }
        : failed('failed');
}

async function complete(
    url: string,
    started: Begun,
    deps: AgreementDeps,
): Promise<AgreementSigned> {
    const key = await deps.getKey(started.options).catch(promptFailure);

    if (key === null || typeof key === 'string') {
        return failed(key ?? 'failed');
    }

    const done = await postJson(
        url,
        { pending: started.pending, credential: assertionPayload(key) },
        deps,
    );

    if (!done.ok) {
        // 404 here: the key is not the one of who marked here, or this browser did not begin it.
        return refusal(done, failed('refused'));
    }

    deps.onAnswer(await done.json());

    return ACCEPTED;
}

/**
 * Signs the agreement apart, before the first mark (criterio 5.1): begins with the version read and the stroke (or none, «No
 * puedo trazar»), has the device sign the challenge (fingerprint, face or PIN) and completes it. Never throws.
 */
export async function signAgreement(
    urls: { options: string; accept: string },
    body: { version: number; stroke: StrokeInput | null },
    deps: AgreementDeps,
): Promise<AgreementSigned> {
    try {
        const started = await begin(urls.options, body, deps);

        return 'kind' in started
            ? started
            : await complete(urls.accept, started, deps);
    } catch {
        return failed('failed');
    }
}
