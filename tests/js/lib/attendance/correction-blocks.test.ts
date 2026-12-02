import { describe, expect, it } from 'vitest';
import {
    compareTitle,
    correctionBlocks,
    requestTitle,
} from '@/lib/attendance/correction-blocks';
import type { CorrectionDetail } from '@/types';

const detail = (
    overrides: Partial<CorrectionDetail> = {},
): CorrectionDetail => ({
    id: 'r1',
    person: { name: 'Abigail Ramos Vargas', jobTitle: 'Auxiliar de almacén' },
    type: 'end',
    requestedAt: '2026-11-24 16:30',
    previousAt: null,
    reason: 'Se me acabó la batería y no pude marcar',
    ageDays: 2,
    status: 'pending',
    note: null,
    day: null,
    effect: {
        sequenceOk: true,
        afterApproval: 'complete',
        reopensWeeks: [],
        noSchedule: false,
        restDay: false,
    },
    support: null,
    ...overrides,
});

describe('correctionBlocks', () => {
    it('says a forgotten mark: nothing in the record, the time asked with its reason, and the day complete', () => {
        expect(correctionBlocks(detail())).toEqual({
            record: { value: 'Sin salida', note: 'Abigail olvidó marcarla' },
            asks: {
                value: 'Salida a las 16:30',
                quote: 'Se me acabó la batería y no pude marcar',
            },
            approve: {
                value: 'El día queda completo',
                note: 'No se reabre ninguna semana',
            },
        });
    });

    it('says a changed hour from the one the record has', () => {
        expect(
            correctionBlocks(detail({ previousAt: '2026-11-24 17:00' })).record,
        ).toEqual({
            value: 'Salida 17:00',
            note: 'Así cuenta hoy en su registro',
        });
    });

    it('leaves out the reason for whoever only views', () => {
        expect(
            correctionBlocks(detail({ reason: null })).asks.quote,
        ).toBeNull();
    });

    it('says the approval would not go through before what it would do', () => {
        const blocks = correctionBlocks(
            detail({
                effect: {
                    sequenceOk: false,
                    afterApproval: 'complete',
                    reopensWeeks: [],
                    noSchedule: false,
                    restDay: false,
                },
            }),
        );

        expect(blocks.approve?.value).toBe('No se podrá aprobar');
    });

    it('says the day would still lack its end, and the weeks it reopens', () => {
        const effect = {
            sequenceOk: true,
            afterApproval: 'missing_end' as const,
            noSchedule: false,
            restDay: false,
        };

        expect(
            correctionBlocks(
                detail({ effect: { ...effect, reopensWeeks: ['2026-11-23'] } }),
            ).approve,
        ).toEqual({
            value: 'Seguiría sin salida',
            note: 'Su semana se reabre para que la responda',
        });
        expect(
            correctionBlocks(
                detail({
                    effect: {
                        ...effect,
                        reopensWeeks: ['2026-11-16', '2026-11-23'],
                    },
                }),
            ).approve?.note,
        ).toBe('Se reabren 2 semanas para que las responda');
    });

    it('has nothing to say of approving a request already resolved', () => {
        expect(
            correctionBlocks(detail({ status: 'approved', effect: null }))
                .approve,
        ).toBeNull();
    });
});

describe('requestTitle', () => {
    it('says who asks what of which day, by the first name', () => {
        expect(requestTitle(detail())).toBe(
            'Abigail pide agregar su salida del martes 24',
        );
        expect(
            requestTitle(
                detail({ type: 'start', previousAt: '2026-11-24 08:40' }),
            ),
        ).toBe('Abigail pide corregir su entrada del martes 24');
    });

    it('names the day the shift began, when the server sends it', () => {
        expect(
            requestTitle(
                detail({
                    requestedAt: '2026-11-25 02:00',
                    day: {
                        date: '2026-11-24',
                        marks: [],
                        asked: { type: 'end', time: '02:00', nextDay: true },
                    },
                }),
            ),
        ).toBe('Abigail pide agregar su salida del martes 24');
    });
});

describe('compareTitle', () => {
    it('names the day both rows draw', () => {
        expect(compareTitle('2026-11-24')).toBe(
            'El martes 24, antes y después en la misma escala',
        );
    });
});
