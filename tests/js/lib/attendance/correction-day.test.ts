import { describe, expect, it } from 'vite-plus/test';

import {
    approveAll,
    decisionLabels,
    decisionsOf,
    rejectWords,
    judge,
    minutesOf,
} from '@/lib/attendance/correction-day';
import { clashOf } from '@/lib/attendance/correction-clash';
import { item, wednesday } from './correction-fixture';

describe('minutesOf', () => {
    it('counts from the midnight of the day, past 24 h on the next one and below zero before', () => {
        expect(minutesOf('2026-12-02 08:56', '2026-12-02')).toBe(536);
        expect(minutesOf('2026-12-03 02:00', '2026-12-02')).toBe(26 * 60);
        expect(minutesOf('2026-12-01 23:00', '2026-12-02')).toBe(-60);
    });
});

describe('approveAll', () => {
    it('starts every mark that waits as approved', () => {
        expect(approveAll(wednesday())).toEqual({
            s: true,
            bs: true,
            be: true,
            e: true,
        });
    });
});

describe('judge', () => {
    it('draws the day with what is approved in place of the marks it corrects, and counts it', () => {
        const detail = wednesday();
        const verdict = judge(detail, approveAll(detail));

        expect(verdict.points.map((point) => [point.at, point.itemId])).toEqual(
            [
                [536, 's'],
                [778, 'bs'],
                [846, 'be'],
                [1138, 'e'],
            ],
        );
        expect(verdict.worked).toBe(8 * 60 + 54);
        expect(verdict.problem).toBeNull();
        expect(verdict.approved).toBe(4);
    });

    it('keeps the record of what is rejected, and changes nothing when all of it is', () => {
        const detail = wednesday();
        const none = judge(detail, {
            s: false,
            bs: false,
            be: false,
            e: false,
        });

        expect(none.points.map((point) => point.at)).toEqual([36, 37, 39, 43]);
        expect(none.problem).toBeNull();
        expect(none.approved).toBe(0);
    });

    it('names the one mark asked that does not fit with the rest', () => {
        const detail = wednesday('06:58');
        const verdict = judge(detail, approveAll(detail));

        expect(verdict.problem).toEqual({
            title: 'La salida pedida (06:58) no cuadra con el resto del día',
            text: 'Recházala con una nota; la persona pide la correcta y se suma a este mismo día. Mientras tanto las demás esperan.',
            culprit: expect.objectContaining({ id: 'e' }),
        });
    });

    it('says which mark is left out of order when part of the day is rejected', () => {
        const detail = wednesday();
        const verdict = judge(detail, {
            s: true,
            bs: true,
            be: true,
            e: false,
        });

        expect(verdict.problem).toEqual({
            title: 'Así el día no queda en orden',
            text: 'La salida (00:43) quedaría sin una entrada antes. Aprueba esa marca o rechaza las demás.',
            culprit: null,
        });
    });

    it('says the mark it would follow, when there is one', () => {
        const detail = wednesday('18:58', {
            items: [item('x', 'end', '08:00')],
            record: [
                { id: 'a', type: 'start', time: '07:00', nextDay: false },
                { id: 'b', type: 'end', time: '07:30', nextDay: false },
            ],
        });

        expect(judge(detail, { x: true }).problem?.text).toBe(
            'La salida (08:00) no puede ir después de la salida (07:30). Aprueba esa marca o rechaza las demás.',
        );
    });

    it('says «del regreso», never «de el»', () => {
        const detail = wednesday('18:58', {
            items: [item('x', 'start', '08:00')],
            record: [
                { id: 'a', type: 'start', time: '07:00', nextDay: false },
                { id: 'b', type: 'break_start', time: '07:10', nextDay: false },
                { id: 'c', type: 'break_end', time: '07:20', nextDay: false },
            ],
        });

        expect(judge(detail, { x: true }).problem?.text).toBe(
            'La entrada (08:00) no puede ir después del regreso de comer (07:20). Aprueba esa marca o rechaza las demás.',
        );
    });

    it('believes the server when it refuses what the day alone would allow', () => {
        const detail = wednesday('18:58', {
            effect: {
                sequenceOk: false,
                reopensWeeks: [],
                noSchedule: true,
                restDay: false,
            },
        });

        expect(judge(detail, approveAll(detail)).problem?.text).toBe(
            'Con esas horas el registro queda en desorden con las marcas de otro día. Rechaza lo que no cuadre.',
        );
    });
});

describe('decisionLabels', () => {
    it('names the two buttons by what is chosen', () => {
        expect(decisionLabels(4, 4)).toEqual({
            reject: 'Rechazar todo',
            confirm: 'Aprobar las 4 marcas',
        });
        expect(decisionLabels(4, 0)).toEqual({
            reject: null,
            confirm: 'Rechazar las 4',
        });
        expect(decisionLabels(4, 3)).toEqual({
            reject: 'Rechazar todo',
            confirm: 'Aprobar 3 y rechazar 1',
        });
        expect(decisionLabels(1, 1)).toEqual({
            reject: 'Rechazar',
            confirm: 'Aprobar solicitud',
        });
        expect(decisionLabels(1, 0)).toEqual({
            reject: null,
            confirm: 'Rechazar solicitud',
        });
    });
});

describe('what is sent', () => {
    it('sends each mark that waits with its decision', () => {
        expect(decisionsOf(wednesday(), { s: true })).toEqual([
            { id: 's', approve: true },
            { id: 'bs', approve: false },
            { id: 'be', approve: false },
            { id: 'e', approve: false },
        ]);
    });

    it('words the dialog by what it rejects and approves', () => {
        expect(rejectWords('Víctor', [{ id: 'e', approve: false }])).toEqual({
            title: 'Rechazar la solicitud de Víctor',
            description:
                'Su registro no cambia. Víctor verá tu nota en «Mi semana» y podrá pedirla de nuevo.',
            submit: 'Rechazar solicitud',
        });
        expect(
            rejectWords('Víctor', [
                { id: 'a', approve: false },
                { id: 'b', approve: false },
            ]).submit,
        ).toBe('Rechazar las 2');
        expect(
            rejectWords('Víctor', [
                { id: 'a', approve: true },
                { id: 'b', approve: false },
            ]),
        ).toMatchObject({
            title: 'Aprobar 1 y rechazar 1',
            description:
                'Lo rechazado queda como está en su registro. Víctor verá tu nota en «Mi semana» y podrá pedirla de nuevo.',
        });
    });
});

describe('clashOf', () => {
    it('says before which mark the one that does not fit falls', () => {
        const detail = wednesday('06:58');
        const { culprit } = judge(detail, approveAll(detail)).problem ?? {};

        expect(culprit && clashOf(detail, culprit)).toEqual({
            asks: 'Antes del regreso de comer, 14:06',
            result: 'La salida queda antes del regreso de comer',
        });
    });

    it('says after which mark it falls when it is too late', () => {
        const detail = wednesday();
        const late = item('s', 'start', '00:36 13:30');
        const moved = { ...detail, items: [late, ...detail.items.slice(1)] };

        expect(clashOf(moved, late)).toEqual({
            asks: 'Después de la salida a comer, 12:58',
            result: 'La entrada queda después de la salida a comer',
        });
    });

    it('says nothing of a mark that is added: the record gives it no neighbours', () => {
        const detail = wednesday('06:58');
        const added = item('e', 'end', '06:58');

        expect(clashOf(detail, added)).toBeNull();
    });
});
