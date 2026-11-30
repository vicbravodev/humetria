import { daysLeftText } from '@/lib/expenses/review';
import { shortDate, shortSpan } from '@/lib/leave/format';
import type { ExpenseApprovalStep, ExpenseRequestDetail } from '@/types';

/** One cell of the strip over the review: what it is, its value and a line under it. */
export type ContextCell = { label: string; value: string; meta: string | null };

/** While an advance given is still to be proven, the days left (or since) count. */
const PROVING = ['released', 'in_review'];

function joined(parts: (string | null)[]): string | null {
    const kept = parts.filter((part) => part !== null && part !== '');

    return kept.length === 0 ? null : kept.join(' · ');
}

function approvedCell(
    request: ExpenseRequestDetail,
    approvals: ExpenseApprovalStep[],
): ContextCell {
    const releasedOn =
        request.releasedOn === null ? null : shortDate(request.releasedOn);
    const given = releasedOn === null ? null : `entregado el ${releasedOn}`;
    const manager = approvals.findLast(
        (step) => step.decision === 'approved' && step.step !== 'Contabilidad',
    );

    if (manager !== undefined) {
        return {
            label: 'Aprobó',
            value: manager.who,
            meta: joined([shortDate(manager.decidedOn), given]),
        };
    }

    if (request.approver !== null) {
        return { label: 'La tiene', value: request.approver, meta: null };
    }

    return {
        label: 'Aprobó',
        value: '—',
        meta: releasedOn === null ? null : `Entregado el ${releasedOn}`,
    };
}

function dueCell(request: ExpenseRequestDetail, today: string): ContextCell {
    if (request.proofDueOn === null) {
        return {
            label: 'Pedida el',
            value: shortDate(request.askedOn),
            meta: null,
        };
    }

    return {
        label: 'Comprobar a más tardar',
        value: shortDate(request.proofDueOn),
        meta: PROVING.includes(request.status)
            ? daysLeftText(today, request.proofDueOn)
            : null,
    };
}

/**
 * The strip over the review (lienzo Revisión): who asked and where they work, the days of the request and its project, who
 * of their managers approved it and when it was given, and until when it is to be proven with the days left.
 */
export function contextCells(
    request: ExpenseRequestDetail,
    approvals: ExpenseApprovalStep[],
    today: string,
): ContextCell[] {
    return [
        {
            label: 'Persona',
            value: request.name,
            meta: joined([request.center, request.area]),
        },
        {
            label: 'Fechas',
            value: shortSpan(request.startsOn, request.endsOn),
            meta:
                request.project === null
                    ? null
                    : `Proyecto: ${request.project}`,
        },
        approvedCell(request, approvals),
        dueCell(request, today),
    ];
}
