/** How a resolved day of corrections ended, in words. */
import {
    clockOf,
    dayName,
    list,
    lower,
    moment,
} from '@/lib/attendance/correction-blocks';
import { recordMarks } from '@/lib/attendance/correction-day';
import { daySpan, workedMinutes } from '@/lib/attendance/day-sequence';
import { duration } from '@/lib/attendance/week-text';
import type { CorrectionDetail, CorrectionItem } from '@/types';

export type ResolvedText = {
    title: string;
    badge: string;
    summary: string;
    note: string | null;
    who: string | null;
};

const BADGES = {
    pending: 'Pendiente',
    approved: 'Aprobada',
    partial: 'Aprobada en parte',
    rejected: 'Rechazada',
} as const;

const ACTORS = {
    pending: 'Resolvió',
    approved: 'Aprobó',
    partial: 'Resolvió',
    rejected: 'Rechazó',
} as const;

const asked = (item: CorrectionItem): string =>
    `${lower(item.type)} ${clockOf(item.requestedAt)}`;

const refused = (item: CorrectionItem): string =>
    item.previousAt === null
        ? `${asked(item)}; no se agregó`
        : `${asked(item)}; sigue la registrada, ${clockOf(item.previousAt)}`;

function summaryOf(detail: CorrectionDetail): string {
    const approved = detail.items.filter((item) => item.status === 'approved');
    const rejected = detail.items.filter((item) => item.status === 'rejected');

    if (detail.status !== 'approved') {
        return [
            ...(approved.length === 0
                ? []
                : [`Aprobada: ${list(approved.map(asked))}.`]),
            ...rejected.map((item) => `Rechazada: ${refused(item)}.`),
        ].join(' ');
    }

    const times = list(approved.map((item) => clockOf(item.requestedAt)));
    const count =
        approved.length === 1
            ? '1 marca corregida'
            : `${approved.length} marcas corregidas`;
    const record = recordMarks(detail);
    const total =
        daySpan(record) === null
            ? ''
            : ` El día queda en ${duration(workedMinutes(record))}.`;

    return `${count}: ${times}.${total}`;
}

function whoResolved(detail: CorrectionDetail): string | null {
    if (detail.resolvedBy === null || detail.resolvedAt === null) {
        return null;
    }

    const once =
        detail.oneNotice && detail.items.length > 1
            ? ' Se envió un solo aviso.'
            : '';

    return `${ACTORS[detail.status]} ${detail.resolvedBy}, ${moment(detail.resolvedAt)}.${once}`;
}

/** How a resolved day ended. */
export function resolvedText(detail: CorrectionDetail): ResolvedText {
    const name = dayName(detail.day);

    return {
        title: `${name.charAt(0).toUpperCase()}${name.slice(1)} · resuelto`,
        badge: BADGES[detail.status],
        summary: summaryOf(detail),
        note: detail.items.find((item) => item.note !== null)?.note ?? null,
        who: whoResolved(detail),
    };
}
