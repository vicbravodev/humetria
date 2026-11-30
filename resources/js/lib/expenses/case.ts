import { shortDate } from '@/lib/leave/format';
import { centsOf, mxnText } from '@/lib/mxn';
import { countOf } from '@/lib/plural';
import type {
    ExpenseRequestDetail,
    ExpenseShortfall,
    PortalExpenseLine,
} from '@/types';

/** A step of what follows on a case: done, the one it is in now, or ahead. */
export type CaseStep = {
    title: string;
    meta: string | null;
    state: 'done' | 'now' | 'next';
};

/** What happened to an advance once it was given: it ran out, something was left over, or its day went by. */
export type ExpenseCase = 'shortfall' | 'leftover' | 'overdue';

/** What was accepted of a category, and how long its bar is next to the largest one. */
export type CategorySpend = {
    category: string;
    cents: number;
    percent: number;
};

/** The cents of an amount the server wrote; none as zero. */
export function cents(amount: string | null): number {
    return amount === null ? 0 : (centsOf(amount) ?? 0);
}

/** «Ana» of «Ana Solís Herrera»: how the page names the person in a sentence. */
export function firstName(name: string): string {
    return name.trim().split(/\s+/)[0] ?? name;
}

/** The case an advance is, if any: overdue first (resolved or not), then the reimbursement of what it did not cover, then what was left over. */
export function expenseCase(request: ExpenseRequestDetail): ExpenseCase | null {
    if (request.kind !== 'advance') {
        return null;
    }

    if (request.overdue || request.overdueResolution !== null) {
        return 'overdue';
    }

    if (request.shortfall !== null) {
        return 'shortfall';
    }

    const left =
        request.status === 'approved'
            ? cents(request.owed)
            : request.status === 'settled'
              ? cents(request.returned)
              : 0;

    return left > 0 ? 'leftover' : null;
}

/** What was given of an advance and what was proven and accepted of it, in cents. */
export function caseFigures(request: ExpenseRequestDetail): {
    given: number;
    proven: number;
} {
    return { given: cents(request.released), proven: cents(request.proven) };
}

/** What was accepted of what was spent, by category (each receipt for what was recognized of it), the largest first. */
export function spentByCategory(lines: PortalExpenseLine[]): CategorySpend[] {
    const totals = new Map<string, number>();

    for (const line of lines) {
        if (line.phase === 'actual' && line.status === 'accepted') {
            totals.set(
                line.category,
                (totals.get(line.category) ?? 0) +
                    cents(line.accepted ?? line.amount),
            );
        }
    }

    const largest = Math.max(0, ...totals.values());

    return [...totals]
        .map(([category, total]) => ({
            category,
            cents: total,
            percent: largest === 0 ? 0 : (total / largest) * 100,
        }))
        .sort((a, b) => b.cents - a.cents);
}

/**
 * What the person wrote of each accepted receipt that went over its cap: why it went past the policy, or without that
 * what it was («Transporte: Lo cambiaron por la junta»).
 */
export function overCapNotes(lines: PortalExpenseLine[]): string[] {
    return lines.flatMap((line) => {
        const note =
            [line.overrunReason, line.description]
                .map((text) => text?.trim() ?? '')
                .find((text) => text !== '') ?? '';

        return line.phase === 'actual' &&
            line.status === 'accepted' &&
            line.exceedsPolicy &&
            note !== ''
            ? [`${line.category}: ${note}`]
            : [];
    });
}

/** «si no contesta en 3 días hábiles»: how long a manager has before the request goes on without them. */
export function unanswered(days: number): string {
    return `si no contesta en ${countOf(days, 'día hábil', 'días hábiles')}`;
}

function on(day: string | null, rest: string): string {
    return day === null ? rest : `${shortDate(day)} · ${rest}`;
}

const PAYS: Omit<CaseStep, 'state'> = {
    title: 'Contabilidad lo paga',
    meta: 'Lo marcará como pagado cuando haga la transferencia',
};

function withManagers(shortfall: ExpenseShortfall): CaseStep {
    const who = shortfall.approver;

    return {
        title:
            who === null
                ? 'Con sus jefes'
                : shortfall.level === 1
                  ? `Con su jefe, ${who}`
                  : `Con ${who}, nivel ${shortfall.level} de ${shortfall.levels}`,
        meta: [
            `Desde el ${shortDate(shortfall.stepStartedOn)}`,
            ...(shortfall.escalationDays === null
                ? []
                : [
                      `${unanswered(shortfall.escalationDays)}, sube al siguiente`,
                  ]),
        ].join(' · '),
        state: 'now',
    };
}

function reimbursementSteps(shortfall: ExpenseShortfall): CaseStep[] {
    switch (shortfall.status) {
        case 'awaiting_manager':
            return [withManagers(shortfall), { ...PAYS, state: 'next' }];
        case 'approved':
            return [
                { title: 'Aprobado', meta: null, state: 'done' },
                { ...PAYS, state: 'now' },
            ];
        case 'settled':
            return [
                { title: 'Aprobado', meta: null, state: 'done' },
                {
                    title: 'Pagado',
                    meta: on(shortfall.settledOn, 'contabilidad lo marcó'),
                    state: 'done',
                },
            ];
        default:
            return [{ title: shortfall.statusLabel, meta: null, state: 'now' }];
    }
}

/** What follows once an advance ran out (lienzo FaltoDinero): it was closed, its reimbursement created, and where that goes now. */
export function shortfallSteps(
    request: ExpenseRequestDetail,
    shortfall: ExpenseShortfall,
): CaseStep[] {
    return [
        {
            title: 'Anticipo cerrado',
            meta: on(
                request.settledOn,
                'contabilidad aceptó el último comprobante',
            ),
            state: 'done',
        },
        {
            title: `Reembolso de ${mxnText(cents(shortfall.amount))} creado`,
            meta: on(shortfall.createdOn, 'automático, ligado a este anticipo'),
            state: 'done',
        },
        ...reimbursementSteps(shortfall),
    ];
}

/** What follows once something was left over: accounting confirms it got it back, and the advance is settled. */
export function leftoverSteps(request: ExpenseRequestDetail): CaseStep[] {
    const settled = request.status === 'settled';

    return [
        {
            title: 'Todo comprobado y aceptado',
            meta: null,
            state: 'done',
        },
        {
            title: settled
                ? 'Contabilidad confirmó que lo recibió'
                : 'Contabilidad confirma que lo recibió',
            meta: settled
                ? null
                : 'Cuando el dinero esté en la cuenta de la empresa',
            state: settled ? 'done' : 'now',
        },
        {
            title: 'Liquidado',
            meta: settled ? on(request.settledOn, 'anticipo cerrado') : null,
            state: settled ? 'done' : 'next',
        },
    ];
}

/** What follows once the day to prove an advance went by: accounting records how it was resolved, and it is settled. */
export function overdueSteps(request: ExpenseRequestDetail): CaseStep[] {
    const resolution = request.overdueResolution;

    return [
        {
            title: 'Venció el plazo para comprobar',
            meta:
                request.proofDueOn === null
                    ? null
                    : `Era el ${shortDate(request.proofDueOn)}`,
            state: 'done',
        },
        resolution === null
            ? {
                  title: 'Contabilidad registra cómo se resolvió',
                  meta: 'Devolución, descuento por nómina o ingreso de la persona',
                  state: 'now',
              }
            : {
                  title: `Se resolvió: ${resolution}`,
                  meta: null,
                  state: 'done',
              },
        {
            title: 'Liquidado',
            meta:
                resolution === null
                    ? null
                    : on(request.settledOn, 'anticipo cerrado'),
            state: resolution === null ? 'next' : 'done',
        },
    ];
}

/** What follows on the case an advance is; nothing for one that came out even. */
export function caseSteps(request: ExpenseRequestDetail): CaseStep[] {
    const kind = expenseCase(request);

    if (kind === 'shortfall' && request.shortfall !== null) {
        return shortfallSteps(request, request.shortfall);
    }

    if (kind === 'leftover') {
        return leftoverSteps(request);
    }

    return kind === 'overdue' ? overdueSteps(request) : [];
}
