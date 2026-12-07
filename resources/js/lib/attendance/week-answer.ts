import { post, sign } from '@/lib/attendance/signed-request';
import type { SignDeps } from '@/lib/attendance/signed-request';
import { failure, weekView } from '@/lib/attendance/week';
import type { WeekOutcome } from '@/lib/attendance/week';
import { requestOptions, assertionPayload } from '@/lib/webauthn';

type Json = Record<string, unknown>;

function isJson(value: unknown): value is Json {
    return typeof value === 'object' && value !== null && !Array.isArray(value);
}

async function weekOf(response: Response): Promise<WeekOutcome> {
    if (!response.ok) {
        return failure(response);
    }

    const week = weekView(await response.json());

    return week === null
        ? { kind: 'failed', reason: 'failed' }
        : { kind: 'done', week };
}

/**
 * Answers a week with its acta (spec «Firma por documento» §8): begins it with `body` (the digest read, and the reason of a
 * dispute), has the device sign the acta's challenge (fingerprint, face or PIN) and completes it, the week coming back answered.
 * A refusal at the start (the week changed, days without cover), or a week given back as it was, ends there. Never throws.
 */
export async function answerWeek(
    url: string,
    body: Record<string, unknown>,
    deps: SignDeps,
): Promise<WeekOutcome> {
    try {
        const begun = await post(url, body, deps);
        const json: unknown = begun.ok ? await begun.clone().json() : null;
        const pending = isJson(json) ? json['pending'] : null;
        const options = isJson(json) ? requestOptions(json['options']) : null;

        if (typeof pending !== 'string' || options === null) {
            return await weekOf(begun);
        }

        const key = await sign(options, deps);

        if (typeof key === 'string') {
            return { kind: 'failed', reason: key };
        }

        const done = await post(
            url,
            { pending, credential: assertionPayload(key) },
            deps,
        );
        done.clone()
            .json()
            .then(deps.onAnswer ?? (() => undefined), () => undefined);

        return await weekOf(done);
    } catch {
        return { kind: 'failed', reason: 'failed' };
    }
}
