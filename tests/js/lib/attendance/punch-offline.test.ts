import { describe, expect, it } from 'vitest';
import { punch, punchMessage } from '@/lib/attendance/punch';
import type { PunchRequest } from '@/lib/attendance/punch';
import {
    lastStepOf,
    offlineSteps,
    readLastStep,
    stepAfterOfflineMark,
} from '@/lib/attendance/punch-offline';
import type { SignedKey } from '@/lib/webauthn';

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
    qr: 'abc',
    position: { lat: 19.4, lng: -99.1, accuracy: 12 },
};

const failingWith = (error: unknown) => ({
    fetcher: () => Promise.reject(error),
    getKey: () => Promise.resolve(key),
    xsrf: null,
});

describe('punch, when there is no network', () => {
    it('says offline when the network fails or the server takes too long, so the app can keep the mark in the queue', async () => {
        for (const error of [
            new TypeError('Failed to fetch'),
            new DOMException('timed out', 'TimeoutError'),
            new DOMException('aborted', 'AbortError'),
        ]) {
            await expect(punch(request, failingWith(error))).resolves.toEqual({
                kind: 'failed',
                reason: 'offline',
                person: null,
            });
        }
    });

    it('fails, but not as offline, for any other error', async () => {
        await expect(
            punch(request, failingWith(new Error('boom'))),
        ).resolves.toEqual({ kind: 'failed', reason: 'failed', person: null });
    });

    it('tells a person with the mode off to try again with signal', () => {
        expect(punchMessage('offline')).toBe(
            'No hay internet. Intente de nuevo cuando tenga señal.',
        );
    });
});

describe('offlineSteps, what the phone last knew (spec 4)', () => {
    const HOUR = 3_600_000;
    const at = 1_794_050_400_000;
    const labels = (steps: { label: string }[]) => steps.map((s) => s.label);
    const unknown = {
        shown: [
            { type: 'start', label: 'Entrada' },
            { type: 'end', label: 'Salida' },
        ],
        folded: {
            title: 'Marcas de comida',
            steps: [
                { type: 'break_start', label: 'Salir a comer' },
                { type: 'break_end', label: 'Regresar de comer' },
            ],
        },
    };

    it('offers the entry and the end, the meal folded, when the phone knows nothing', () => {
        expect(offlineSteps(null, at)).toEqual(unknown);
    });

    it('gives the one step that helps now from what it knew less than 16 hours ago, and every other mark under «Otra marca» (board 4)', () => {
        const steps = offlineSteps(
            { next: ['break_start', 'end'], hadBreak: false, at },
            at + 16 * HOUR - 1,
        );

        expect(labels(steps.shown)).toEqual(['Salir a comer']);
        expect(steps.folded.title).toBe('Otra marca');
        expect(labels(steps.folded.steps)).toEqual([
            'Marcar salida',
            'Marcar entrada',
            'Regresar de comer',
        ]);
    });

    it('takes what it knew 16 hours ago or more for another day: never the meal of yesterday', () => {
        expect(
            offlineSteps(
                { next: ['break_end', 'end'], hadBreak: true, at },
                at + 16 * HOUR,
            ),
        ).toEqual(unknown);
    });

    it('offers the end of the meal from a break, and the end first once back from it', () => {
        const meal = offlineSteps(
            { next: ['break_end', 'end'], hadBreak: true, at },
            at,
        );
        const back = offlineSteps(
            { next: ['break_start', 'end'], hadBreak: true, at },
            at,
        );

        expect(labels(meal.shown)).toEqual(['Regresar de comer']);
        expect(labels(meal.folded.steps)).toEqual([
            'Terminar mi jornada',
            'Marcar entrada',
            'Salir a comer',
        ]);
        expect(labels(back.shown)).toEqual(['Marcar salida']);
        expect(labels(back.folded.steps)).toEqual([
            'Otra pausa',
            'Marcar entrada',
            'Regresar de comer',
        ]);
    });

    it('offers the entry after a day ended, with no form of a return: nothing is refused without a connection', () => {
        const steps = offlineSteps(
            { next: ['start'], hadBreak: false, at },
            at,
        );

        expect(labels(steps.shown)).toEqual(['Marcar entrada']);
        expect(labels(steps.folded.steps)).toEqual([
            'Salir a comer',
            'Regresar de comer',
            'Marcar salida',
        ]);
    });

    it("keeps what it knew a little after the screen's clock (it renews each minute), up to 5 minutes", () => {
        expect(
            labels(
                offlineSteps(
                    { next: ['break_end', 'end'], hadBreak: true, at },
                    at - 5 * 60_000,
                ).shown,
            ),
        ).toEqual(['Regresar de comer']);
    });

    it('takes what it knew more than 5 minutes after the clock of the phone for unknown: a clock moved back keeps nothing fresh', () => {
        expect(
            offlineSteps(
                { next: ['break_end', 'end'], hadBreak: true, at },
                at - 5 * 60_000 - 1,
            ),
        ).toEqual(unknown);
    });

    it('offers the entry and the end when what it knew names no mark', () => {
        expect(
            offlineSteps({ next: ['nap'], hadBreak: false, at }, at),
        ).toEqual(unknown);
    });
});

describe('lastStepOf', () => {
    const mark = (type: string) => ({ type, time: '09:00' });

    it('keeps what may come next, when, and a break taken since the last start only', () => {
        expect(
            lastStepOf(
                {
                    marks: [
                        mark('start'),
                        mark('break_start'),
                        mark('break_end'),
                    ],
                    next: ['break_start', 'end'],
                },
                5,
            ),
        ).toEqual({ next: ['break_start', 'end'], hadBreak: true, at: 5 });
        expect(
            lastStepOf(
                {
                    marks: [
                        mark('start'),
                        mark('break_start'),
                        mark('break_end'),
                        mark('end'),
                        mark('start'),
                    ],
                    next: ['break_start', 'end'],
                },
                5,
            ).hadBreak,
        ).toBe(false);
    });

    it('counts a break of a day whose start is not among its marks', () => {
        expect(
            lastStepOf(
                { marks: [mark('break_start')], next: ['break_end', 'end'] },
                5,
            ).hadBreak,
        ).toBe(true);
        expect(
            lastStepOf({ marks: [mark('end')], next: ['start'] }, 5).hadBreak,
        ).toBe(false);
    });

    it('counts a break of a day with no start among its marks, whether it came before or after an end', () => {
        expect(
            lastStepOf(
                { marks: [mark('break_start'), mark('end')], next: ['start'] },
                5,
            ).hadBreak,
        ).toBe(true);
        expect(
            lastStepOf(
                {
                    marks: [mark('end'), mark('break_start')],
                    next: ['break_end', 'end'],
                },
                5,
            ).hadBreak,
        ).toBe(true);
    });
});

describe('readLastStep', () => {
    it('reads a record it kept and nothing else', () => {
        const kept = { next: ['start'], hadBreak: false, at: 5 };

        expect(readLastStep(kept)).toEqual(kept);
        expect(readLastStep(null)).toBeNull();
        expect(readLastStep('start')).toBeNull();
        expect(readLastStep({ hadBreak: false, at: 5 })).toBeNull();
        expect(readLastStep({ ...kept, next: [1] })).toBeNull();
        expect(readLastStep({ ...kept, next: 'start' })).toBeNull();
        expect(readLastStep({ next: ['start'], at: 5 })).toBeNull();
        expect(readLastStep({ ...kept, hadBreak: 'no' })).toBeNull();
        expect(readLastStep({ next: ['start'], hadBreak: false })).toBeNull();
        expect(readLastStep({ ...kept, at: '5' })).toBeNull();
    });
});

describe('stepAfterOfflineMark, a mark saved without a connection', () => {
    it('advances what the phone knows: after «Salir a comer» it offers «Regresar de comer»', () => {
        const after = stepAfterOfflineMark('break_start', 7);

        expect(after).toEqual({
            next: ['break_end', 'end'],
            hadBreak: true,
            at: 7,
        });
        expect(offlineSteps(after, 7).shown[0]?.label).toBe(
            'Regresar de comer',
        );
    });

    it('follows the order of the marks, with a break counted until the day ends or starts again', () => {
        expect(stepAfterOfflineMark('start', 7)).toEqual({
            next: ['break_start', 'end'],
            hadBreak: false,
            at: 7,
        });
        expect(stepAfterOfflineMark('break_end', 7)).toEqual({
            next: ['break_start', 'end'],
            hadBreak: true,
            at: 7,
        });
        expect(stepAfterOfflineMark('end', 7)).toEqual({
            next: ['start'],
            hadBreak: false,
            at: 7,
        });
    });
});
