import type { CaseStep } from '@/lib/expenses/case';
import { cents, unanswered } from '@/lib/expenses/case';
import { pesosText } from '@/lib/expenses/pesos';
import { shortDate } from '@/lib/leave/format';
import { centsOf } from '@/lib/mxn';
import { rawPesos } from '@/lib/pesos-input';
import { countOf } from '@/lib/plural';
import type {
    PortalExpenseAttention,
    PortalExpenseDetail,
    PortalExpenseLine,
} from '@/types';

/** The screens a request of the person opens on (lienzo Portal*): what they do next decides it. */
export type PortalScreen =
    | 'prove'
    | 'overdue'
    | 'fix'
    | 'leftover'
    | 'waiting'
    | 'detail';

/** The calendar days from one Y-m-d to another, negative once it went by; noon in UTC, so no change of hour moves it. */
function daysBetween(from: string, to: string): number {
    const day = 24 * 60 * 60 * 1000;

    return Math.round(
        (Date.parse(`${to}T12:00:00Z`) - Date.parse(`${from}T12:00:00Z`)) / day,
    );
}

/** «Faltan 4 días», «Falta 1 día», «Vence hoy», «Venció el 18 nov 2026»: the day to prove an advance, seen from today. */
export function dueLabel(today: string, dueOn: string): string {
    const left = daysBetween(today, dueOn);

    if (left < 0) {
        return `Venció el ${shortDate(dueOn)}`;
    }

    if (left === 0) {
        return 'Vence hoy';
    }

    return left === 1 ? 'Falta 1 día' : `Faltan ${left} días`;
}

/** What waits on the person, said as what they do next. */
export function attentionTitle(item: PortalExpenseAttention): string {
    switch (item.kind) {
        case 'prove':
            return 'Comprobar anticipo';
        case 'overdue':
            return 'Su plazo venció';
        case 'fix':
            return `Corrija ${countOf(item.rejected, 'comprobante', 'comprobantes')}`;
        case 'return':
            return `Devuelva ${pesosText(item.owed ?? '0')}`;
    }
}

/** Which screen a request opens on: proving an advance (or past its day), fixing rejected receipts, returning what was left over, waiting on someone, or its detail. */
export function portalScreen(
    request: PortalExpenseDetail,
    lines: PortalExpenseLine[],
): PortalScreen {
    switch (request.status) {
        case 'released':
            return request.overdue ? 'overdue' : 'prove';
        case 'in_review':
            return lines.some(
                (line) => line.phase === 'actual' && line.status === 'rejected',
            )
                ? 'fix'
                : 'detail';
        case 'approved':
            return request.kind === 'advance' && request.returned !== null
                ? 'leftover'
                : 'detail';
        case 'awaiting_manager':
        case 'awaiting_accounting':
            return 'waiting';
        default:
            return 'detail';
    }
}

/**
 * What was given of an advance and what was spent of it, in cents: accepted (for what was recognized), still to review, and
 * what is left to prove; and apart, what the company paid with its card or its wallet (rejected aside), never proven of the
 * advance (C-27).
 */
export function proofFigures(
    released: string | null,
    lines: PortalExpenseLine[],
): {
    given: number;
    accepted: number;
    pending: number;
    left: number;
    company: number;
} {
    const spent = lines.filter((line) => line.phase === 'actual');
    const own = spent.filter((line) => line.paidWith === 'own');
    const sum = (status: PortalExpenseLine['status']) =>
        own
            .filter((line) => line.status === status)
            .reduce(
                (total, line) =>
                    total +
                    cents(
                        status === 'accepted'
                            ? (line.accepted ?? line.amount)
                            : line.amount,
                    ),
                0,
            );
    const given = cents(released);
    const accepted = sum('accepted');
    const pending = sum('pending');
    const company = spent
        .filter((line) => line.paidWith !== 'own' && line.status !== 'rejected')
        .reduce((total, line) => total + cents(line.amount), 0);

    return {
        given,
        accepted,
        pending,
        left: Math.max(0, given - accepted - pending),
        company,
    };
}

/** Where a request that waits goes: sent, with whom it is now (and the days before it goes up), and what comes after. */
export function waitingSteps(request: PortalExpenseDetail): CaseStep[] {
    const manager = request.status === 'awaiting_manager';
    const who =
        request.approver === null ? 'Con su jefe' : `Con ${request.approver}`;

    return [
        { title: 'Enviada', meta: shortDate(request.askedOn), state: 'done' },
        {
            title: manager ? who : 'Con contabilidad',
            meta:
                manager && request.escalationDays !== null
                    ? `${unanswered(request.escalationDays).replace(/^s/, 'S')}, pasa a su jefe.`
                    : null,
            state: 'now',
        },
        {
            title:
                request.kind === 'advance'
                    ? 'Entrega del dinero'
                    : 'Pago del reembolso',
            meta: null,
            state: 'next',
        },
    ];
}

/** The cents of what the lines of a request ask for, as they are written («1,600.50»); what cannot be read counts as nothing. */
export function linesTotal(amounts: string[]): number {
    return amounts.reduce(
        (total, amount) => total + (centsOf(rawPesos(amount)) ?? 0),
        0,
    );
}

/**
 * What cancelling a request means for the person: what was given of an advance and not proven is returned; a reimbursement
 * nobody reviews anymore, and its expenses do not go back to «Por enviar» (P3); anything else just stops.
 */
export function cancelNote(
    kind: PortalExpenseDetail['kind'],
    given: boolean,
): string {
    if (given) {
        return 'Lo que no comprobó del anticipo tendrá que devolverlo.';
    }

    return kind === 'reimbursement'
        ? 'Ya no lo revisará nadie. Sus gastos no regresan a «Por enviar» y sus facturas quedan libres para usarlas otra vez.'
        : 'Ya no seguirá su camino. Puede pedir otra cuando la necesite.';
}
