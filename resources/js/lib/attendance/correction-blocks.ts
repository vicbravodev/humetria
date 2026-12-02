import { firstName } from '@/lib/attendance/correction-effects';
import { markName } from '@/lib/attendance/next-step';
import { dayTitle } from '@/lib/attendance/week-text';
import type { CorrectionDetail, CorrectionEffect } from '@/types';

/**
 * The three blocks at the top of a request (board Corrección): what the record says, what the person asks and what
 * approving it would do. Every word comes from what the server sent; nothing here counts hours of its own.
 */

export type CorrectionBlocks = {
    record: { value: string; note: string };
    asks: { value: string; quote: string | null };
    /** Null once resolved: there is nothing left to approve. */
    approve: { value: string; note: string } | null;
};

/** «16:30» of the server's local «Y-m-d H:i». */
const clock = (local: string): string => local.split(' ')[1] ?? '';

function approveValue(effect: CorrectionEffect): string {
    if (!effect.sequenceOk) {
        return 'No se podrá aprobar';
    }

    return effect.afterApproval === 'missing_end'
        ? 'Seguiría sin salida'
        : 'El día queda completo';
}

function weeksNote(weeks: number): string {
    if (weeks === 0) {
        return 'No se reabre ninguna semana';
    }

    return weeks === 1
        ? 'Su semana se reabre para que la responda'
        : `Se reabren ${weeks} semanas para que las responda`;
}

export function correctionBlocks(detail: CorrectionDetail): CorrectionBlocks {
    const name = markName(detail.type);
    const { effect } = detail;

    return {
        record:
            detail.previousAt === null
                ? {
                      value: `Sin ${name.toLowerCase()}`,
                      note: `${firstName(detail.person.name)} olvidó marcarla`,
                  }
                : {
                      value: `${name} ${clock(detail.previousAt)}`,
                      note: 'Así cuenta hoy en su registro',
                  },
        asks: {
            value: `${name} a las ${clock(detail.requestedAt)}`,
            quote: detail.reason,
        },
        approve:
            effect === null
                ? null
                : {
                      value: approveValue(effect),
                      note: weeksNote(effect.reopensWeeks.length),
                  },
    };
}

/** «martes 24»: the day the request falls in (the one its shift began, when the server sends it). */
function dayName(date: string): string {
    return dayTitle(date).split(' ').slice(0, 2).join(' ').toLowerCase();
}

/** «Abigail pide agregar su salida del martes 24». */
export function requestTitle(detail: CorrectionDetail): string {
    const date = detail.day?.date ?? detail.requestedAt.split(' ')[0] ?? '';
    const verb = detail.previousAt === null ? 'agregar' : 'corregir';

    return `${firstName(detail.person.name)} pide ${verb} su ${markName(detail.type).toLowerCase()} del ${dayName(date)}`;
}

/** «El martes 24, antes y después en la misma escala». */
export function compareTitle(date: string): string {
    return `El ${dayName(date)}, antes y después en la misma escala`;
}
