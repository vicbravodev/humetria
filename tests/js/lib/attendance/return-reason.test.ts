import { describe, expect, it, vi } from 'vitest';
import { punch } from '@/lib/attendance/punch';
import type { PunchRequest } from '@/lib/attendance/punch';
import type { SignedKey } from '@/lib/webauthn';
import {
    asksReturnReason,
    reasonFor,
    returnReason,
} from '@/lib/attendance/return-reason';

describe('returnReason', () => {
    it('takes the reason as written, without the spaces around it', () => {
        expect(returnReason('  Volví a cerrar el inventario. ')).toBe(
            'Volví a cerrar el inventario.',
        );
    });

    it('takes 1 and 500 characters, and none or 501 as no reason', () => {
        expect(returnReason('a')).toBe('a');
        expect(returnReason('a'.repeat(500))).toBe('a'.repeat(500));
        expect(returnReason('a'.repeat(501))).toBeNull();
        expect(returnReason('')).toBeNull();
        expect(returnReason('   ')).toBeNull();
    });
});

describe('asksReturnReason', () => {
    it('opens the form for a start the server says is a return without its reason', () => {
        expect(
            asksReturnReason({
                kind: 'error',
                text: 'x',
                reason: 'return_reason_required',
            }),
        ).toBe(true);
    });

    it('opens it for nothing else', () => {
        expect(asksReturnReason(null)).toBe(false);
        expect(
            asksReturnReason({
                kind: 'error',
                text: 'x',
                reason: 'qr_expired',
            }),
        ).toBe(false);
        expect(asksReturnReason({ kind: 'done', text: 'Listo.' })).toBe(false);
    });
});

describe('reasonFor', () => {
    it('sends the reason written with a start only', () => {
        expect(reasonFor('start', ' Volví. ')).toEqual({ reason: 'Volví.' });
        expect(reasonFor('end', 'Volví.')).toEqual({});
        expect(reasonFor('break_start', 'Volví.')).toEqual({});
    });

    it('sends none while nothing valid is written', () => {
        expect(reasonFor('start', '  ')).toEqual({});
        expect(reasonFor('start', 'a'.repeat(501))).toEqual({});
    });
});

describe('punch, a return', () => {
    const key: SignedKey = {
        rawId: new Uint8Array([9]).buffer,
        type: 'public-key',
        response: {
            clientDataJSON: new Uint8Array([1]).buffer,
            authenticatorData: new Uint8Array([2]).buffer,
            signature: new Uint8Array([3]).buffer,
            userHandle: new Uint8Array([4]).buffer,
        },
    };
    const request: PunchRequest = {
        optionsUrl: '/me/acme/punch/options',
        punchUrl: '/me/acme/punch',
        type: 'start',
        qr: null,
        position: null,
    };

    /** The body the mark was sent with, the server answering the options and then refusing the mark. */
    async function sent(sentRequest: PunchRequest): Promise<unknown> {
        const fetcher = vi.fn<typeof fetch>((url) =>
            Promise.resolve(
                new Response(
                    url === request.optionsUrl
                        ? JSON.stringify({
                              challenge: 'AQID',
                              rpId: 'localhost',
                          })
                        : '{}',
                    { status: url === request.optionsUrl ? 200 : 500 },
                ),
            ),
        );
        await punch(sentRequest, {
            fetcher,
            getKey: () => Promise.resolve(key),
            xsrf: null,
        });
        const body = fetcher.mock.calls[1]?.[1]?.body;

        return typeof body === 'string' ? JSON.parse(body) : null;
    }

    it('sends the reason of a return when there is one, and nothing of it otherwise', async () => {
        await expect(
            sent({ ...request, returnReason: 'Volví a cerrar el inventario.' }),
        ).resolves.toMatchObject({
            mark_type: 'start',
            return_reason: 'Volví a cerrar el inventario.',
        });
        await expect(sent(request)).resolves.not.toHaveProperty(
            'return_reason',
        );
    });
});
