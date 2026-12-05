/** The one mark asked that does not fit with a person's day, in words (board 03). */
import {
    article,
    capital,
    clock,
    contracted,
    dayWith,
    minutesOf,
} from '@/lib/attendance/correction-day';
import type { DayPoint } from '@/lib/attendance/day-sequence';
import { markName } from '@/lib/attendance/next-step';
import type { CorrectionDetail, CorrectionItem } from '@/types';

/**
 * Where the one mark that does not fit falls against the mark the record has next to it, as that one would read: «Antes
 * del regreso de comer, 14:06». Null for a mark that is added.
 */
export function clashOf(
    detail: CorrectionDetail,
    culprit: CorrectionItem,
): { asks: string; result: string } | null {
    const place = detail.record.findIndex((mark) => mark.id === culprit.markId);

    if (place === -1) {
        return null;
    }

    const rest = detail.items.filter((item) => item !== culprit);
    const at = minutesOf(culprit.requestedAt, detail.day);
    const neighbour = (offset: number): DayPoint | undefined => {
        const mark = detail.record[place + offset];
        const asked = rest.find((item) => item.markId === mark?.id);

        return mark === undefined
            ? undefined
            : dayWith(detail, asked === undefined ? [] : [asked]).find(
                  (point) =>
                      asked === undefined
                          ? point.itemId === null && point.type === mark.type
                          : point.itemId === asked.id,
              );
    };
    const [before, after] = [neighbour(-1), neighbour(1)];
    const early = before !== undefined && at < before.at;
    const other = early ? before : after;

    if (other === undefined || (!early && at <= other.at)) {
        return null;
    }

    const side = early ? 'antes' : 'después';
    const name = (type: string) =>
        `${article(type)} ${markName(type).toLowerCase()}`;

    return {
        asks: contracted(
            `${capital(side)} de ${name(other.type)}, ${clock(other.at)}`,
        ),
        result: contracted(
            `${capital(name(culprit.type))} queda ${side} de ${name(other.type)}`,
        ),
    };
}

/** «Rechazar solo la salida». */
export const rejectAloneLabel = (type: string): string =>
    `Rechazar solo ${article(type)} ${markName(type).toLowerCase()}`;
