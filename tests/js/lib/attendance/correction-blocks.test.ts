import { describe, expect, it } from 'vite-plus/test';

import {
    compareTitle,
    correctionBlocks,
    requestSubtitle,
    requestTitle,
} from '@/lib/attendance/correction-blocks';
import { resolvedText } from '@/lib/attendance/correction-resolved-text';
import { approveAll, judge } from '@/lib/attendance/correction-day';
import { item, wednesday } from './correction-fixture';

const blocks = (detail = wednesday(), approvals = approveAll(detail)) =>
    correctionBlocks(detail, judge(detail, approvals));

describe('requestTitle', () => {
    it('names the day and how many marks, or the one mark', () => {
        expect(requestTitle(wednesday())).toBe(
            'Víctor pide corregir su miércoles 2 · 4 marcas',
        );
        expect(
            requestTitle(
                wednesday('18:58', { items: [item('x', 'end', '16:30')] }),
            ),
        ).toBe('Víctor pide agregar su salida del miércoles 2');
    });
});

describe('requestSubtitle', () => {
    it('says the post, when it was asked and why, each reason once', () => {
        expect(requestSubtitle(wednesday())).toBe(
            'Operaciones · pidió el 4 de diciembre a las 09:24 · «Me equivoqué»',
        );
    });

    it('leaves the reason out for whoever only views', () => {
        const detail = wednesday('18:58', {
            items: [{ ...item('x', 'end', '16:30'), reason: null }],
        });

        expect(requestSubtitle(detail)).toBe(
            'Operaciones · pidió el 4 de diciembre a las 09:24',
        );
    });
});

describe('correctionBlocks', () => {
    it('says what the record has, what is asked and how it ends', () => {
        expect(blocks()).toEqual([
            {
                title: 'El registro dice',
                value: '5 min trabajados',
                note: 'Entrada 00:36 y salida 00:43',
            },
            {
                title: 'Pide',
                value: '08:56 a 18:58',
                note: 'Comida de 12:58 a 14:06',
            },
            {
                title: 'Si lo resuelves así',
                value: '8 h 54 min',
                note: 'Su semana se reabre para que la responda',
            },
        ]);
    });

    it('says it cannot be approved, or that it stays as it is', () => {
        expect(blocks(wednesday('06:58')).slice(1)).toEqual([
            {
                title: 'Pide',
                value: 'Salida a las 06:58',
                note: 'Antes del regreso de comer, 14:06',
            },
            {
                title: 'Si lo resuelves así',
                value: 'No se puede aprobar',
                note: 'La salida queda antes del regreso de comer',
            },
        ]);
        expect(
            blocks(wednesday(), {
                s: false,
                bs: false,
                be: false,
                e: false,
            })[2],
        ).toEqual({
            title: 'Si lo resuelves así',
            value: 'Queda como está',
            note: 'Se rechazan las 4',
        });
    });

    it('reads one forgotten mark: nothing in the record, the day without its end or complete', () => {
        const detail = wednesday('18:58', {
            items: [item('x', 'end', '16:30')],
            record: [{ id: 'a', type: 'start', time: '07:55', nextDay: false }],
            effect: {
                sequenceOk: true,
                reopensWeeks: [],
                noSchedule: false,
                restDay: false,
            },
        });

        expect(blocks(detail)).toEqual([
            {
                title: 'El registro dice',
                value: 'Sin salida',
                note: 'Entrada 07:55',
            },
            {
                title: 'Pide',
                value: 'Salida a las 16:30',
                note: 'No está en su registro',
            },
            {
                title: 'Si lo resuelves así',
                value: '8 h 35 min',
                note: 'No se reabre ninguna semana',
            },
        ]);
        expect(blocks({ ...detail, record: [] })[0]).toEqual({
            title: 'El registro dice',
            value: 'Sin marcas',
            note: 'Ese día no hay nada en su registro',
        });
    });
});

describe('compareTitle', () => {
    it('names the day on the same scale', () => {
        expect(compareTitle('2026-12-02')).toBe(
            'El miércoles 2, antes y después en la misma escala',
        );
    });
});

describe('resolvedText', () => {
    const done = (status: 'approved' | 'rejected') => ({ status });
    const record = [
        { id: 'a', type: 'start', time: '07:55', nextDay: false },
        { id: 'b', type: 'end', time: '16:30', nextDay: false },
    ];

    it('says the marks corrected, what the day counts and who resolved it with one notice', () => {
        const detail = wednesday('18:58', {
            status: 'approved',
            resolvedBy: 'Rosa Gil',
            resolvedAt: '2026-12-04 10:05',
            oneNotice: true,
            record,
            items: [
                { ...item('s', 'start', '00:36 07:55'), ...done('approved') },
                { ...item('e', 'end', '16:30'), ...done('approved') },
            ],
        });

        expect(resolvedText(detail)).toEqual({
            title: 'Miércoles 2 · resuelto',
            badge: 'Aprobada',
            summary:
                '2 marcas corregidas: 07:55 y 16:30. El día queda en 8 h 35 min.',
            note: null,
            who: 'Aprobó Rosa Gil, 4 de diciembre a las 10:05. Se envió un solo aviso.',
        });
    });

    it('says what was approved and what was rejected, with the note', () => {
        const detail = wednesday('18:58', {
            status: 'partial',
            resolvedBy: 'Rosa Gil',
            resolvedAt: '2026-12-04 10:05',
            record,
            items: [
                {
                    ...item('s', 'start', '07:55 07:00'),

                    status: 'rejected',
                    note: 'Llegaste a las 7:55.',
                },
                { ...item('e', 'end', '16:30'), ...done('approved') },
            ],
        });

        expect(resolvedText(detail)).toEqual({
            title: 'Miércoles 2 · resuelto',
            badge: 'Aprobada en parte',
            summary:
                'Aprobada: salida 16:30. Rechazada: entrada 07:00; sigue la registrada, 07:55.',
            note: 'Llegaste a las 7:55.',
            who: 'Resolvió Rosa Gil, 4 de diciembre a las 10:05.',
        });
    });

    it('says a rejected mark that was never added', () => {
        const detail = wednesday('18:58', {
            status: 'rejected',
            items: [
                {
                    ...item('e', 'end', '16:30'),

                    status: 'rejected',
                    note: null,
                },
            ],
        });

        expect(resolvedText(detail)).toMatchObject({
            badge: 'Rechazada',
            summary: 'Rechazada: salida 16:30; no se agregó.',
            who: null,
        });
    });
});
