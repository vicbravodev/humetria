import {
    caseFigures,
    cents,
    expenseCase,
    firstName,
} from '@/lib/expenses/case';
import { shortDate } from '@/lib/leave/format';
import { mxnText } from '@/lib/mxn';
import type { ExpenseRequestDetail } from '@/types';

/** What a case says happened (lienzo FaltoDinero, «Qué pasó»): one sentence, a short why, and the gap its bars show. */
export type CaseStory = {
    headline: string;
    explanation: string;
    gap: { label: string; cents: number };
    /** The title of what follows. */
    next: string;
};

const ACCEPTED = 'Todo lo que comprobó fue aceptado';

function shortfallStory(request: ExpenseRequestDetail): CaseStory {
    const owed = cents(request.shortfall?.amount ?? null);
    const amount = mxnText(owed);

    return {
        headline: `${firstName(request.name)} gastó ${amount} más de lo que se le entregó`,
        explanation: `${ACCEPTED} y pasó de lo que se le entregó. Se cerró el anticipo y se abrió un reembolso por ${amount}, que sigue el camino normal: sus jefes lo aprueban y contabilidad se lo paga.`,
        gap: {
            label:
                request.shortfall?.status === 'settled'
                    ? 'Se le reembolsó'
                    : 'Le falta recibir',
            cents: owed,
        },
        next: 'Reembolso por la diferencia',
    };
}

function leftoverStory(request: ExpenseRequestDetail, left: number): CaseStory {
    const amount = mxnText(left);
    const settled = request.status === 'settled';

    return {
        headline: `A ${firstName(request.name)} le sobraron ${amount} del anticipo`,
        explanation: `${ACCEPTED} y gastó menos de lo que se le entregó. ${
            settled
                ? `Devolvió ${amount} y el anticipo quedó liquidado.`
                : `Devuelve ${amount} a la empresa; cuando contabilidad confirme que lo recibió, el anticipo queda liquidado.`
        }`,
        gap: { label: settled ? 'Devolvió' : 'Por devolver', cents: left },
        next: 'Devolución de lo que sobró',
    };
}

function overdueStory(request: ExpenseRequestDetail, left: number): CaseStory {
    const amount = mxnText(left);
    const resolution = request.overdueResolution;
    const due =
        request.proofDueOn === null
            ? 'venció'
            : `venció el ${shortDate(request.proofDueOn)}`;

    return {
        headline: `${firstName(request.name)} no comprobó ${amount} a tiempo`,
        explanation:
            resolution === null
                ? `El plazo para comprobar ${due} y faltan ${amount}. Contabilidad registra qué se hizo con lo que falta; la plataforma no mueve dinero ni calcula impuestos.`
                : `El plazo para comprobar ${due} y faltaron ${amount}. Se resolvió: ${resolution}.`,
        gap: {
            label: resolution === null ? 'Falta comprobar' : 'No se comprobó',
            cents: left,
        },
        next: 'Resolver lo que falta',
    };
}

/** What happened to an advance in plain words: how much more was spent, left over, or not proven by its day; null for none. */
export function caseStory(request: ExpenseRequestDetail): CaseStory | null {
    const { given, proven } = caseFigures(request);

    switch (expenseCase(request)) {
        case 'shortfall':
            return shortfallStory(request);
        case 'leftover':
            return leftoverStory(request, given - proven);
        case 'overdue':
            return overdueStory(request, given - proven);
        default:
            return null;
    }
}
