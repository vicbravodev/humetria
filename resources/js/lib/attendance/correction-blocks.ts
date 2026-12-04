import {
    clock,
    minutesOf,
    recordMarks,
    type Verdict,
} from '@/lib/attendance/correction-day';
import { daySpan, workedMinutes } from '@/lib/attendance/day-sequence';
import { markName } from '@/lib/attendance/next-step';
import { firstName } from '@/lib/attendance/punch-view';
import { dayTitle, duration } from '@/lib/attendance/week-text';
import type { CorrectionDetail, CorrectionItem, CorrectionRow } from '@/types';

/** The words of a person's day of corrections: its title, the three blocks that say it at a glance, and how it ended. */

export type CorrectionBlock = { title: string; value: string; note: string };

export type ResolvedText = {
    title: string;
    badge: string;
    summary: string;
    note: string | null;
    who: string | null;
};

/** «16:30» of the server's local «Y-m-d H:i». */
export const clockOf = (local: string): string => local.split(' ')[1] ?? '';

/** «miércoles 2», of «Y-m-d». */
export function dayName(date: string): string {
    return dayTitle(date).split(' ').slice(0, 2).join(' ').toLowerCase();
}

/** «4 de diciembre a las 09:24», of «Y-m-d H:i». */
function moment(local: string): string {
    const date = dayTitle(local.split(' ')[0] ?? '')
        .split(' ')
        .slice(1)
        .join(' ');

    return `${date} a las ${clockOf(local)}`;
}

/** «a», «a y b», «a, b y c». */
export function list(parts: readonly string[]): string {
    return parts.length < 2
        ? (parts[0] ?? '')
        : `${parts.slice(0, -1).join(', ')} y ${parts.at(-1) ?? ''}`;
}

const lower = (type: string): string => markName(type).toLowerCase();

/** «Víctor pide corregir su miércoles 2 · 4 marcas». */
export function requestTitle(row: CorrectionRow): string {
    const first = firstName(row.person.name);
    const [only] = row.items;
    const verb = row.items.every((item) => item.previousAt === null)
        ? 'agregar'
        : 'corregir';

    return row.items.length === 1 && only !== undefined
        ? `${first} pide ${verb} su ${lower(only.type)} del ${dayName(row.day)}`
        : `${first} pide ${verb} su ${dayName(row.day)} · ${row.items.length} marcas`;
}

/** The post, when it was asked and what the person wrote, each reason once (only whoever manages receives them). */
export function requestSubtitle(row: CorrectionRow): string {
    const reasons = new Set(
        row.items.flatMap((item) =>
            item.reason === null ? [] : [`«${item.reason}»`],
        ),
    );

    return [
        row.person.jobTitle,
        `pidió el ${moment(row.askedAt)}`,
        ...reasons,
    ].join(' · ');
}

function recordBlock(detail: CorrectionDetail): CorrectionBlock {
    const marks = recordMarks(detail);
    const title = 'El registro dice';

    if (marks.length === 0) {
        return {
            title,
            value: 'Sin marcas',
            note: 'Ese día no hay nada en su registro',
        };
    }

    const span = daySpan(marks);
    const note = list(
        marks
            .filter((mark) => mark.type === 'start' || mark.type === 'end')
            .map((mark, place) => {
                const name = markName(mark.type);

                return `${place === 0 ? name : name.toLowerCase()} ${clock(mark.at)}`;
            }),
    );
    const lacks = marks.some((mark) => mark.type === 'start')
        ? 'Sin salida'
        : 'Sin entrada';

    return {
        title,
        value:
            span === null
                ? lacks
                : `${duration(workedMinutes(marks))} trabajados`,
        note,
    };
}

const find = (
    items: readonly CorrectionItem[],
    type: string,
): string | null => {
    const item = items.find((asked) => asked.type === type);

    return item === undefined ? null : clockOf(item.requestedAt);
};

function asksBlock(detail: CorrectionDetail): CorrectionBlock {
    const title = 'Pide';
    const { items } = detail;
    const [only] = items;

    if (items.length === 1 && only !== undefined) {
        return {
            title,
            value: `${markName(only.type)} a las ${clockOf(only.requestedAt)}`,
            note:
                only.previousAt === null
                    ? 'No está en su registro'
                    : `En lugar de las ${clockOf(only.previousAt)}`,
        };
    }

    const ordered = [...items].sort(
        (a, b) =>
            minutesOf(a.requestedAt, detail.day) -
            minutesOf(b.requestedAt, detail.day),
    );
    const [start, end] = [find(ordered, 'start'), find(ordered, 'end')];
    const [out, back] = [
        find(ordered, 'break_start'),
        find(ordered, 'break_end'),
    ];
    const each = list(
        ordered.map(
            (item) => `${lower(item.type)} ${clockOf(item.requestedAt)}`,
        ),
    );
    const meal =
        out !== null && back !== null ? `Comida de ${out} a ${back}` : each;

    return start !== null && end !== null
        ? { title, value: `${start} a ${end}`, note: meal }
        : { title, value: `${items.length} marcas`, note: each };
}

function weeksNote(weeks: number): string {
    if (weeks === 0) {
        return 'No se reabre ninguna semana';
    }

    return weeks === 1
        ? 'Su semana se reabre para que la responda'
        : `Se reabren ${weeks} semanas para que las responda`;
}

function resultBlock(
    detail: CorrectionDetail,
    verdict: Verdict,
): CorrectionBlock {
    const title = 'Si lo resuelves así';

    if (verdict.approved === 0) {
        return {
            title,
            value: 'Queda como está',
            note:
                detail.items.length === 1
                    ? 'Se rechaza la marca'
                    : `Se rechazan las ${detail.items.length}`,
        };
    }

    if (verdict.problem !== null) {
        return {
            title,
            value: 'No se puede aprobar',
            note: 'Mira abajo qué marca lo impide',
        };
    }

    return {
        title,
        value:
            daySpan(verdict.points) === null
                ? 'Seguiría sin salida'
                : duration(verdict.worked),
        note: weeksNote(detail.effect?.reopensWeeks.length ?? 0),
    };
}

export function correctionBlocks(
    detail: CorrectionDetail,
    verdict: Verdict,
): CorrectionBlock[] {
    return [
        recordBlock(detail),
        asksBlock(detail),
        resultBlock(detail, verdict),
    ];
}

/** «El miércoles 2, antes y después en la misma escala». */
export function compareTitle(date: string): string {
    return `El ${dayName(date)}, antes y después en la misma escala`;
}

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
