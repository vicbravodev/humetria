import {
    misfitIndex,
    workedMinutes,
    type DayPoint,
} from '@/lib/attendance/day-sequence';
import { markName } from '@/lib/attendance/next-step';
import type { CorrectionDetail, CorrectionItem } from '@/types';

/**
 * A person's day as RH is deciding it: with each mark asked approved or rejected, how the day would read, what it would
 * count and whether it would stay in order. Said before sending; the server refuses what it refuses.
 */

/** Which of the marks that wait are approved, by request id. */
export type Approvals = Record<string, boolean>;

export type DayMark = DayPoint & {
    /** The request that puts it there; null for a mark of the record. */
    itemId: string | null;
    /** The request corrects a mark; false for one it adds. */
    moved: boolean;
};

export type DayProblem = {
    title: string;
    text: string;
    /** The one mark asked that does not fit with the others: RH may reject it alone and leave the rest waiting. */
    culprit: CorrectionItem | null;
};

export type Verdict = {
    points: DayMark[];
    approved: number;
    worked: number;
    problem: DayProblem | null;
};

const DAY = 24 * 60;

/** «Y-m-d H:i» as minutes from the midnight of `day` («Y-m-d»). */
export function minutesOf(local: string, day: string): number {
    const [date = '', time = ''] = local.split(' ');
    const [hours = 0, minutes = 0] = time.split(':').map(Number);
    const days = (Date.parse(date) - Date.parse(day)) / (DAY * 60 * 1000);

    return days * DAY + hours * 60 + minutes;
}

export function approveAll(detail: CorrectionDetail): Approvals {
    return Object.fromEntries(detail.items.map((item) => [item.id, true]));
}

/** The marks of the record that day, as minutes of it. */
export function recordMarks(detail: CorrectionDetail): DayMark[] {
    return detail.record.map((mark) => {
        const [hours = 0, minutes = 0] = mark.time.split(':').map(Number);

        return {
            type: mark.type,
            at: (mark.nextDay ? DAY : 0) + hours * 60 + minutes,
            itemId: null,
            moved: false,
        };
    });
}

/** The day with these requests made: each one in place of the mark it corrects, or added; in order of time. */
export function dayWith(
    detail: CorrectionDetail,
    made: readonly CorrectionItem[],
): DayMark[] {
    const replaced = new Set(made.map((item) => item.markId));
    const record = recordMarks(detail).filter(
        (_, place) => !replaced.has(detail.record[place]?.id ?? ''),
    );
    const asked = made.map((item) => ({
        type: item.type,
        at: minutesOf(item.requestedAt, detail.day),
        itemId: item.id,
        moved: item.markId !== null,
    }));

    return [...record, ...asked].sort((a, b) => a.at - b.at);
}

export const clock = (minutes: number): string => {
    const inDay = ((minutes % DAY) + DAY) % DAY;

    return `${String(Math.floor(inDay / 60)).padStart(2, '0')}:${String(inDay % 60).padStart(2, '0')}`;
};

export const article = (type: string): string =>
    type === 'break_end' ? 'el' : 'la';

const named = (mark: DayPoint): string =>
    `${article(mark.type)} ${markName(mark.type).toLowerCase()} (${clock(mark.at)})`;

/** «de el regreso» is said «del regreso». */
export const contracted = (text: string): string =>
    text.replace(/\bde el\b/gu, 'del');

export const capital = (text: string): string =>
    text.charAt(0).toUpperCase() + text.slice(1);

/** The one request without whose mark (neither the old time nor the new) the rest of the day follows. */
function culpritOf(
    detail: CorrectionDetail,
    made: readonly CorrectionItem[],
): CorrectionItem | null {
    const alone = made.filter((item) => {
        const rest = dayWith(detail, made).filter(
            (mark) => mark.itemId !== item.id,
        );

        return misfitIndex(rest) === null;
    });

    return made.length > 1 && alone.length === 1 ? (alone[0] ?? null) : null;
}

function outOfOrder(
    detail: CorrectionDetail,
    made: readonly CorrectionItem[],
    /** The day up to the first mark that does not follow, that one last. */
    upTo: readonly DayMark[],
): DayProblem {
    const culprit =
        made.length === detail.items.length ? culpritOf(detail, made) : null;

    if (culprit !== null) {
        const name = markName(culprit.type).toLowerCase();
        const time = culprit.requestedAt.split(' ')[1] ?? '';

        return {
            title: `${capital(article(culprit.type))} ${name} pedid${article(culprit.type) === 'el' ? 'o' : 'a'} (${time}) no cuadra con el resto del día`,
            text: 'Recházala con una nota; la persona pide la correcta y se suma a este mismo día. Mientras tanto las demás esperan.',
            culprit,
        };
    }

    const mark = upTo.at(-1) ?? { type: '', at: 0 };
    const before = upTo.at(-2);
    const why =
        before === undefined
            ? 'quedaría sin una entrada antes'
            : `no puede ir después de ${named(before)}`;

    return {
        title: 'Así el día no queda en orden',
        text: contracted(
            `${capital(named(mark))} ${why}. Aprueba esa marca o rechaza las demás.`,
        ),
        culprit: null,
    };
}

export function judge(detail: CorrectionDetail, approvals: Approvals): Verdict {
    const made = detail.items.filter((item) => approvals[item.id] === true);
    const points = dayWith(detail, made);
    const verdict = {
        points,
        approved: made.length,
        worked: workedMinutes(points),
    };
    const place = made.length === 0 ? null : misfitIndex(points);

    if (place !== null) {
        return {
            ...verdict,
            problem: outOfOrder(detail, made, points.slice(0, place + 1)),
        };
    }

    // The server reads the days around it too; only all of it at once is what it has judged.
    const refused =
        made.length === detail.items.length &&
        detail.effect?.sequenceOk === false;

    return {
        ...verdict,
        problem: refused
            ? {
                  title: 'Así el día no queda en orden',
                  text: 'Con esas horas el registro queda en desorden con las marcas de otro día. Rechaza lo que no cuadre.',
                  culprit: null,
              }
            : null,
    };
}

export type Decision = { id: string; approve: boolean };

/** What is sent: each mark that waits with its decision; one not named is rejected. */
export function decisionsOf(
    detail: CorrectionDetail,
    approvals: Approvals,
): Decision[] {
    return detail.items.map((item) => ({
        id: item.id,
        approve: approvals[item.id] === true,
    }));
}

/** The dialog of the note, by how many it rejects and whether it approves any. */
export function rejectWords(
    first: string,
    decisions: readonly Decision[],
): { title: string; description: string; submit: string } {
    const rejected = decisions.filter((decision) => !decision.approve).length;
    const approved = decisions.length - rejected;
    const one = rejected === 1;
    const reads = `${first} verá tu nota en «Mi semana» y podrá pedirla de nuevo.`;

    if (approved > 0) {
        return {
            title: `Aprobar ${approved} y rechazar ${rejected}`,
            description: `Lo rechazado queda como está en su registro. ${reads}`,
            submit: `Aprobar ${approved} y rechazar ${rejected}`,
        };
    }

    return {
        title: one
            ? `Rechazar la solicitud de ${first}`
            : `Rechazar las ${rejected} solicitudes de ${first}`,
        description: `Su registro no cambia. ${reads}`,
        submit: one ? 'Rechazar solicitud' : `Rechazar las ${rejected}`,
    };
}

/** The two buttons at the foot, by how many of the marks are approved: rejecting all, and sending what is chosen. */
export function decisionLabels(
    total: number,
    approved: number,
): { reject: string | null; confirm: string } {
    if (approved === 0) {
        return {
            reject: null,
            confirm:
                total === 1 ? 'Rechazar solicitud' : `Rechazar las ${total}`,
        };
    }

    if (total === 1) {
        return { reject: 'Rechazar', confirm: 'Aprobar solicitud' };
    }

    return {
        reject: 'Rechazar todo',
        confirm:
            approved === total
                ? `Aprobar las ${total} marcas`
                : `Aprobar ${approved} y rechazar ${total - approved}`,
    };
}
