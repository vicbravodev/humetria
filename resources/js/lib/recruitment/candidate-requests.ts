import type { DataRequestKind } from '@/types';

const ASKED: Record<DataRequestKind, string> = {
    access: 'Pidió sus datos',
    rectification: 'Pidió corregir sus datos',
    cancellation: 'Pidió borrar sus datos',
    opposition: 'Se opuso al uso de sus datos',
};

/** What the candidate reads of a request on its way: what, when, and until when the company answers. */
export function filedLine(
    kind: DataRequestKind,
    filed: { receivedOn: string; dueOn: string },
): string {
    const answer = `${ASKED[kind]} el ${filed.receivedOn}. La empresa responde a más tardar el ${filed.dueOn}`;

    // Once an erasure is answered the person is blocked: their link no longer opens.
    return kind === 'cancellation'
        ? `${answer}; al hacerlo, este enlace deja de abrir.`
        : `${answer}.`;
}
