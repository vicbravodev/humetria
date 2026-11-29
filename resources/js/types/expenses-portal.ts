import type { ExpenseRequestStatus, PortalExpenseLine } from './expenses';

/** A request of the person in their portal; its amount in pesos as the form writes it («4200.50»). */
export type PortalExpenseRequest = {
    id: string;
    kind: 'advance' | 'reimbursement';
    kindLabel: string;
    startsOn: string;
    endsOn: string;
    reason: string;
    amount: string;
    status: ExpenseRequestStatus;
    statusLabel: string;
};

/**
 * What waits on the person in «Mis gastos»: an advance to prove or past its day, receipts accounting rejected, or what was
 * left over of an advance to return. What was added to prove it leaves the rejected receipts aside.
 */
export type PortalExpenseAttention = {
    id: string;
    kind: 'prove' | 'overdue' | 'fix' | 'return';
    reason: string;
    startsOn: string;
    endsOn: string;
    released: string | null;
    proven: string;
    proofDueOn: string | null;
    rejected: number;
    owed: string | null;
};

/** One request of the person, opened: its reason, its project and who has it (none once it left the managers). */
export type PortalExpenseDetail = PortalExpenseRequest & {
    project: string | null;
    approver: string | null;
    /** What the person is to return of an advance waiting for it, or cancelled after its money was given. */
    returned: string | null;
    /** What was given of an advance, and the day to prove it by; null before its money was given. */
    released: string | null;
    proofDueOn: string | null;
    /** Past its day without its proof (or with a rejected receipt not replaced), and nobody resolved it yet. */
    overdue: boolean;
    /** The day it was asked for, Y-m-d in Mexico City. */
    askedOn: string;
    /** While a manager has it, the business days of the rule before it goes on to the next one; null otherwise. */
    escalationDays: number | null;
};

/** A request of the team that waits for the manager in their portal: who asks, for what, and its lines. */
export type TeamExpenseRequest = {
    id: string;
    name: string;
    kindLabel: string;
    amount: string;
    startsOn: string;
    endsOn: string;
    reason: string;
    project: string | null;
    /** The level it is at and how many it takes. */
    level: number;
    levels: number;
    lines: PortalExpenseLine[];
};
