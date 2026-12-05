import { describe, expect, it, vi } from 'vitest';
import { signAgreement } from '@/lib/attendance/agreement-signature';
import type { StrokeInput } from '@/lib/signature-stroke';
import type { SignedKey } from '@/lib/webauthn';

const begun = {
    pending: 'p-1',
    options: { challenge: 'AQID', rpId: 'localhost' },
};

const signed: SignedKey = {
    rawId: new Uint8Array([9]).buffer,
    type: 'public-key',
    response: {
        clientDataJSON: new Uint8Array([1]).buffer,
        authenticatorData: new Uint8Array([2]).buffer,
        signature: new Uint8Array([3]).buffer,
        userHandle: null,
    },
};

const urls = { options: '/agreement/options', accept: '/agreement' };
const stroke: StrokeInput = {
    w: 1000,
    h: 400,
    strokes: [
        [
            [0, 0],
            [1, 1],
        ],
    ],
};
const outdated = {
    reason: 'agreement_outdated',
    agreement: { version: 2, body: 'Nuevo.' },
};

function bodyOf(call: Parameters<typeof fetch> | undefined): unknown {
    const body = call?.[1]?.body;

    return typeof body === 'string' ? JSON.parse(body) : null;
}

function server(...answers: Response[]) {
    const fetcher = vi.fn<typeof fetch>();
    answers.forEach((answer) => fetcher.mockResolvedValueOnce(answer));

    return fetcher;
}

const json = (body: unknown, status = 200) =>
    new Response(JSON.stringify(body), { status });

function deps(
    fetcher: typeof fetch,
    key: Promise<SignedKey | null> = Promise.resolve(signed),
) {
    return {
        fetcher,
        xsrf: 't',
        getKey: vi.fn().mockReturnValue(key),
        onAnswer: vi.fn(),
    };
}

describe('signAgreement', () => {
    it('begins with the version read and the stroke, signs, completes, and keeps the tickets of the answer', async () => {
        const fetcher = server(
            json(begun),
            json({ accepted: true, tickets: ['t'] }),
        );
        const used = deps(fetcher);

        expect(await signAgreement(urls, { version: 1, stroke }, used)).toEqual(
            { kind: 'accepted' },
        );
        expect(fetcher.mock.calls[0]?.[0]).toBe('/agreement/options');
        expect(bodyOf(fetcher.mock.calls[0])).toEqual({ version: 1, stroke });
        expect(fetcher.mock.calls[1]?.[0]).toBe('/agreement');
        expect(bodyOf(fetcher.mock.calls[1])).toMatchObject({
            pending: 'p-1',
        });
        expect(used.onAnswer).toHaveBeenCalledWith({
            accepted: true,
            tickets: ['t'],
        });
    });

    it('takes an agreement already accepted without asking the key', async () => {
        const used = deps(server(json({ accepted: true })));

        expect(
            await signAgreement(urls, { version: 1, stroke: null }, used),
        ).toEqual({ kind: 'accepted' });
        expect(used.getKey).not.toHaveBeenCalled();
    });

    it('gives the current version to read when the one read is no longer, at the start or at the end', async () => {
        expect(
            await signAgreement(
                urls,
                { version: 1, stroke },
                deps(server(json(outdated, 409))),
            ),
        ).toEqual({ kind: 'outdated', agreement: outdated.agreement });
        expect(
            await signAgreement(
                urls,
                { version: 1, stroke },
                deps(server(json(begun), json(outdated, 409))),
            ),
        ).toEqual({ kind: 'outdated', agreement: outdated.agreement });
    });

    it('sends back to Marcar when the browser no longer remembers who marked, and refuses a key of someone else', async () => {
        expect(
            await signAgreement(
                urls,
                { version: 1, stroke },
                deps(server(json({}, 404))),
            ),
        ).toEqual({ kind: 'forgotten' });
        expect(
            await signAgreement(
                urls,
                { version: 1, stroke },
                deps(server(json(begun), json({}, 404))),
            ),
        ).toEqual({ kind: 'failed', reason: 'refused' });
    });

    it('says why it failed: a stroke refused, the prompt closed, the server broke, no signal, an answer it cannot read', async () => {
        const cancelled = Promise.reject(
            new DOMException('closed', 'NotAllowedError'),
        );
        const cases: [ReturnType<typeof deps>, string][] = [
            [deps(server(json({}, 422))), 'invalid'],
            [deps(server(json(begun)), cancelled), 'cancelled'],
            [deps(server(json(begun)), Promise.resolve(null)), 'failed'],
            [deps(server(json(begun), json({}, 500))), 'server'],
            [deps(server(json({ nothing: true }))), 'failed'],
            [deps(server(json(null))), 'failed'],
            [deps(server(json({ reason: 'x' }, 409))), 'failed'],
            [
                deps(vi.fn<typeof fetch>().mockRejectedValue(new TypeError())),
                'failed',
            ],
        ];

        for (const [used, reason] of cases) {
            expect(
                await signAgreement(urls, { version: 1, stroke }, used),
            ).toEqual({ kind: 'failed', reason });
            expect(used.onAnswer).not.toHaveBeenCalled();
        }
    });
});
