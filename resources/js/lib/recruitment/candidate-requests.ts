import type { DataRequestKind } from '@/types';

/** What the candidate reads of a request on its way, under its right: when they asked and until when the company answers. */
export function filedLine(
    kind: DataRequestKind,
    filed: { receivedOn: string; dueOn: string },
): string {
    const answer = `Lo pidió el ${filed.receivedOn}. La empresa responde a más tardar el ${filed.dueOn}`;

    // Once an erasure is answered the person is blocked: their link no longer opens.
    return kind === 'cancellation'
        ? `${answer}; al hacerlo, este enlace deja de abrir.`
        : `${answer}.`;
}
