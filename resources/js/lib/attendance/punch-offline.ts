import { nextSteps, suggestedSteps } from '@/lib/attendance/next-step';
import type { MarkType, Step } from '@/lib/attendance/next-step';
import type { PunchDay } from '@/lib/attendance/punch';

/**
 * What the phone last knew of its person's day, from the server's answer to a mark or a mark it saved without a connection: what may come next, whether a break was
 * taken since the start, and when the phone learned it (its own clock, in milliseconds). No name: the shell names nobody.
 */
export type LastStep = { next: string[]; hadBreak: boolean; at: number };

/** Older than this, what the phone knew is of another day: the hours after which an end is taken as forgotten (16). */
const STALE_MS = 16 * 60 * 60 * 1000;
const CLOCK_SLACK_MS = 5 * 60 * 1000;

/** The buttons of Marcar without a connection: those shown, and the others folded under a title. */
export type OfflineSteps = {
    shown: Step[];
    folded: { title: string; steps: Step[] };
};

const EVERY: readonly MarkType[] = ['start', 'break_start', 'break_end', 'end'];

/** With nothing recent known, the phone cannot ask anybody: the entry and the end, and the meal's marks folded. */
const UNKNOWN: OfflineSteps = {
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

/**
 * The steps without a connection (spec 4): what the phone knew less than 16 hours ago gives the step that helps now, as with a
 * connection but with no margin (the hours are not known here), alone and big (board 4), and every other mark under «Otra marca»; older, or nothing
 * known, the entry and the end with the meal's marks folded. Nothing is refused: every mark stays one tap away.
 */
export function offlineSteps(last: LastStep | null, now: number): OfflineSteps {
    const fresh = freshStep(last, now);

    if (fresh === null) {
        return UNKNOWN;
    }

    const { primary, others } = suggestedSteps({
        next: fresh.next,
        hadBreak: fresh.hadBreak,
        early: null,
        returning: false,
    });

    if (primary === null) {
        return UNKNOWN;
    }

    const offered = [primary, ...others];
    const rest = nextSteps(
        EVERY.filter((type) => !offered.some((step) => step.type === type)),
    );

    return {
        shown: [primary],
        folded: {
            title: 'Otra marca',
            steps: [
                ...others,
                ...(rest.primary === null
                    ? []
                    : [rest.primary, ...rest.others]),
            ],
        },
    };
}

/**
 * What the phone knew, when it still says something of now: less than 16 hours old. A datum from well after the phone's clock (a
 * clock moved back) says nothing of now; a little after is the screen's clock, renewed each minute, behind a mark just saved.
 */
export function freshStep(last: LastStep | null, now: number): LastStep | null {
    return last === null ||
        last.at - now > CLOCK_SLACK_MS ||
        now - last.at >= STALE_MS
        ? null
        : last;
}

/** What the phone keeps of an accepted mark's day, at `at`: a break since the last start counts. */
export function lastStepOf(
    day: Pick<PunchDay, 'marks' | 'next'>,
    at: number,
): LastStep {
    const types = day.marks.map((mark) => mark.type);

    return {
        next: day.next,
        hadBreak: types
            .slice(Math.max(types.lastIndexOf('start'), 0))
            .includes('break_start'),
        at,
    };
}

/** What may come after each mark (MarkType::allowedAfter on the server). */
const AFTER: Record<MarkType, string[]> = {
    start: ['break_start', 'end'],
    break_start: ['break_end', 'end'],
    break_end: ['break_start', 'end'],
    end: ['start'],
};

/**
 * What the phone knows once it saved a mark without a connection, at `at`: the step after it (after «Salir a comer»,
 * «Regresar de comer»), a break counted from the meal until the day ends or starts again.
 */
export function stepAfterOfflineMark(type: MarkType, at: number): LastStep {
    return {
        next: AFTER[type],
        hadBreak: type === 'break_start' || type === 'break_end',
        at,
    };
}

/** A kept record read back; null when it is not one (damaged, or of another shape). */
export function readLastStep(value: unknown): LastStep | null {
    if (typeof value !== 'object' || value === null || !('next' in value)) {
        return null;
    }

    const { next } = value;
    const hadBreak = 'hadBreak' in value ? value.hadBreak : null;
    const at = 'at' in value ? value.at : null;

    return Array.isArray(next) &&
        next.every((step) => typeof step === 'string') &&
        typeof hadBreak === 'boolean' &&
        typeof at === 'number'
        ? { next, hadBreak, at }
        : null;
}
