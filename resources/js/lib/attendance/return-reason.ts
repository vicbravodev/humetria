import type { MarkType } from '@/lib/attendance/next-step';
import type { PunchFeedback } from '@/lib/attendance/punch-state';

/**
 * «Regresé a trabajar» (spec 5): a start after a day closed with its end asks why the person came back. The server says when
 * it is a return (`return_reason_required`); here only what is written is read.
 */

/** The most the reason may hold, as the server takes it. */
export const RETURN_REASON_MAX = 500;

/** The reason written, without the spaces around it; null for none, or one longer than 500 characters. */
export function returnReason(text: string): string | null {
    const reason = text.trim();

    return reason === '' || reason.length > RETURN_REASON_MAX ? null : reason;
}

/** The last answer refused a start that is a return because it came without its reason: the form opens. */
export function asksReturnReason(feedback: PunchFeedback | null): boolean {
    return (
        feedback?.kind === 'error' &&
        feedback.reason === 'return_reason_required'
    );
}

/** What a mark carries of the reason written: only a start, and only a reason that can be sent (the server drops it if no return). */
export function reasonFor(type: MarkType, text: string): { reason?: string } {
    const reason = type === 'start' ? returnReason(text) : null;

    return reason === null ? {} : { reason };
}
