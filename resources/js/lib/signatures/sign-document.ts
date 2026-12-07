import type { SignedKey } from '@/lib/webauthn';
import { assertionPayload, requestOptions } from '@/lib/webauthn';
import type { StrokeInput } from '@/lib/signature-stroke';
import type { HttpDeps } from '@/lib/worker-access/http';
import {
    answerFailure,
    postJson,
    promptFailure,
    redirectOf,
} from '@/lib/worker-access/http';

/**
 * Why a signature did not end in an acta: the prompt was closed, the key did not prove the signer, the document changed in
 * between, the account has no key, the stroke was refused, the browser cannot use keys, the server broke, or no signal.
 */
export type SignFailure =
    | 'cancelled'
    | 'refused'
    | 'changed'
    | 'no_key'
    | 'invalid'
    | 'unsupported'
    | 'server'
    | 'failed';

export type SignDeps = HttpDeps & {
    /** `navigator.credentials.get()`, narrowed to a signature or null. */
    getKey: (
        options: PublicKeyCredentialRequestOptions,
    ) => Promise<SignedKey | null>;
};

type Begun = { pending: string; options: PublicKeyCredentialRequestOptions };

async function reasonOf(response: Response): Promise<string | null> {
    const json: unknown = await response.json();

    return typeof json === 'object' &&
        json !== null &&
        'reason' in json &&
        typeof json.reason === 'string'
        ? json.reason
        : null;
}

/** The signature begun (its id and the options whose challenge is the manifest's hash), or why not. */
async function begin(
    url: string,
    body: { stroke: StrokeInput | null; answer?: Record<string, string> },
    deps: SignDeps,
): Promise<Begun | SignFailure> {
    const response = await postJson(url, body, deps);

    if (response.status === 409 && (await reasonOf(response)) === 'no_key') {
        return 'no_key';
    }

    if (!response.ok) {
        return response.status === 422
            ? 'invalid'
            : answerFailure(response.status);
    }

    return begun(await response.json());
}

/** The answer of `options`: the signature's id and the options for the device; null when it is not that. */
function begun(json: unknown): Begun | 'failed' {
    if (typeof json !== 'object' || json === null) {
        return 'failed';
    }

    const pending = 'pending' in json ? json.pending : null;
    const options = 'options' in json ? requestOptions(json.options) : null;

    return typeof pending === 'string' && options !== null
        ? { pending, options }
        : 'failed';
}

async function complete(
    url: string,
    started: Begun,
    deps: SignDeps,
): Promise<{ redirect: string } | SignFailure> {
    let key: SignedKey | null;

    try {
        key = await deps.getKey(started.options);
    } catch (error) {
        return promptFailure(error);
    }

    if (key === null) {
        return 'failed';
    }

    const done = await postJson(
        url,
        { pending: started.pending, credential: assertionPayload(key) },
        deps,
    );

    if (done.status === 409) {
        return 'changed';
    }

    if (!done.ok) {
        return done.status === 422 ? 'refused' : answerFailure(done.status);
    }

    const redirect = await redirectOf(done);

    return redirect === null ? 'failed' : { redirect };
}

/**
 * Signs the document: begins with the stroke (or none, «No puedo trazar») and the answer, has the device sign the challenge
 * (the person verifies with their fingerprint, face or PIN) and completes it. Where to go once signed, or why not. Never throws.
 */
export async function signDocument(
    urls: { options: string; store: string },
    body: { stroke: StrokeInput | null; answer?: Record<string, string> },
    deps: SignDeps,
): Promise<{ redirect: string } | SignFailure> {
    try {
        const started = await begin(urls.options, body, deps);

        return typeof started === 'string'
            ? started
            : await complete(urls.store, started, deps);
    } catch {
        return 'failed';
    }
}
