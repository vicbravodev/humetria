/**
 * What the person and RH wrote, as RH's page of a person says it (board Persona). The words come only to whoever manages
 * the registro (criterio v0.12, M4): whoever only reads learns that the week was disputed and whether RH resolved it, never
 * a quote, and never an empty one.
 */

import type { PersonCorrection } from '@/types';

type DisputedWeek = {
    status: string;
    disputed: boolean;
    disputeReason: string | null;
    resolution: string | null;
};

/** The notice of a disputed week: a warning while it waits for RH, information once RH resolved it; null with no dispute. */
export function disputeWords(
    week: DisputedWeek,
): { text: string; tone: 'warning' | 'info' } | null {
    if (!week.disputed) {
        return null;
    }

    const tone = week.status === 'disputed' ? 'warning' : 'info';

    if (week.disputeReason === null) {
        return {
            text:
                tone === 'warning'
                    ? 'Objetó la semana.'
                    : 'Objetó la semana y RH ya la resolvió.',
            tone,
        };
    }

    return {
        text: [
            `Objetó la semana: «${week.disputeReason}».`,
            ...(week.resolution === null
                ? []
                : [`RH le respondió: «${week.resolution}».`]),
        ].join(' '),
        tone,
    };
}

/** What the person asked and RH answered of a request, each in its line; null for what does not reach the page. */
export function requestWords(
    request: Pick<PersonCorrection, 'reason' | 'note'>,
): { said: string | null; answered: string | null } {
    return {
        said: request.reason === null ? null : `Dice: «${request.reason}»`,
        answered:
            request.note === null ? null : `RH respondió: «${request.note}»`,
    };
}

/** What a week with no marks says: a week away is no week to answer (#240); another may be days the person had to work. */
export function emptyWeek(
    status: string,
    name: string,
    title: string,
): { title: string; text: string } {
    return status === 'away'
        ? {
              title: 'Ausente esta semana',
              text: `${name} estuvo de vacaciones o con permiso y no marcó: no tiene semana que responder.`,
          }
        : {
              title: 'Sin marcas esta semana',
              text: `${name} no marcó ${title.toLowerCase()}. Revisa si esos días le tocaba trabajar.`,
          };
}
