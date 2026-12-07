import { describe, expect, it, vi } from 'vitest';
import { signDocument } from '@/lib/signatures/sign-document';
import { signMessage } from '@/lib/signatures/sign-messages';
import type { SignFailure } from '@/lib/signatures/sign-document';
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

const urls = { options: '/sign/options', store: '/sign' };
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

/** The JSON body a call of the fetcher sent. */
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
    return { fetcher, xsrf: 't', getKey: vi.fn().mockReturnValue(key) };
}

describe('signDocument', () => {
    it('begins with the stroke, signs the challenge and completes the pending', async () => {
        const fetcher = server(json(begun), json({ redirect: '/done' }));

        expect(await signDocument(urls, { stroke }, deps(fetcher))).toEqual({
            redirect: '/done',
        });

        const first = fetcher.mock.calls[0];
        const last = fetcher.mock.calls[1];
        expect(first?.[0]).toBe('/sign/options');
        expect(bodyOf(first)).toEqual({ stroke });
        expect(last?.[0]).toBe('/sign');
        expect(bodyOf(last)).toMatchObject({
            pending: 'p-1',
            credential: { id: 'CQ' },
        });
    });

    it('says why it did not begin', async () => {
        const cases: [Response, SignFailure][] = [
            [json({ reason: 'no_key' }, 409), 'no_key'],
            [json({ message: 'x' }, 422), 'invalid'],
            [json({}, 404), 'failed'],
            [json({}, 500), 'server'],
            [json({ pending: 'p-1' }), 'failed'],
            [json(null), 'failed'],
        ];

        for (const [answer, failure] of cases) {
            expect(
                await signDocument(
                    urls,
                    { stroke: null },
                    deps(server(answer)),
                ),
            ).toBe(failure);
        }
    });

    it('says why it did not complete', async () => {
        const cases: [Response, SignFailure][] = [
            [json({ reason: 'changed' }, 409), 'changed'],
            [json({ reason: 'unverified' }, 422), 'refused'],
            [json({}, 503), 'server'],
            [json({}), 'failed'],
        ];

        for (const [answer, failure] of cases) {
            expect(
                await signDocument(
                    urls,
                    { stroke },
                    deps(server(json(begun), answer)),
                ),
            ).toBe(failure);
        }
    });

    it('says the prompt was closed, or that the device gave nothing', async () => {
        const closed = Promise.reject(
            new DOMException('no', 'NotAllowedError'),
        );

        expect(
            await signDocument(
                urls,
                { stroke },
                deps(server(json(begun)), closed),
            ),
        ).toBe('cancelled');
        expect(
            await signDocument(
                urls,
                { stroke },
                deps(server(json(begun)), Promise.resolve(null)),
            ),
        ).toBe('failed');
    });

    it('never throws without signal', async () => {
        const fetcher = vi
            .fn<typeof fetch>()
            .mockRejectedValue(new TypeError('offline'));

        expect(await signDocument(urls, { stroke }, deps(fetcher))).toBe(
            'failed',
        );
    });
});

describe('signMessage', () => {
    it('treats the person as usted in the portal and says tú in the panel', () => {
        expect(signMessage('changed', 'usted')).toContain('Léalo de nuevo');
        expect(signMessage('changed', 'tu')).toContain('Léelo de nuevo');
        expect(signMessage('no_key', 'tu')).toContain('Seguridad');
    });
});
