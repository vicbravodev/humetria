/** The tabs of the settings of Gastos. */
export type ExpenseSettingsTab = 'rules' | 'centers' | 'approvers';

/** The rules of Gastos for the whole company; the threshold in pesos as the form shows it, or null for none. */
export type ExpenseSettingData = {
    approvalLevels: number;
    threshold: string | null;
    escalationBusinessDays: number;
    proofBusinessDays: number;
    blockOpenAdvances: boolean;
    /** Whether accounting is told of the caps of the LISR beside each invoice (C-25). */
    isrCapWarnings: boolean;
    /** The business days accounting has to undo one of its decisions (C-29); null, no limit. */
    undoDays: number | null;
};

/** A work center in use: whether Gastos is on there, its active people and its requests still open. */
export type ExpenseCenterRow = {
    id: string;
    name: string;
    enabled: boolean;
    people: number;
    open: number;
};

/** A person whose expenses someone other than their manager approves first. */
export type ExpenseApproverRow = {
    employeeId: string;
    employee: string;
    approverId: string;
    approver: string;
};

/** The tabs of the catalogs of Gastos. */
export type ExpenseCatalogsTab = 'categories' | 'projects';

/** A category of expense, with the SAT prefixes that suggest it. */
export type ExpenseCategoryRow = {
    id: string;
    name: string;
    satPrefixes: string[];
    archived: boolean;
};

/** A project or client a request may name. */
export type ExpenseProjectRow = { id: string; name: string; archived: boolean };

/** Whom a policy of expenses goes to; the most specific wins. */
export type ExpensePolicyScope = 'default' | 'staff_group' | 'job_grade';

/** A policy of expenses with its caps in pesos as the form shows them, by category id; none is no cap. */
export type ExpensePolicyRow = {
    id: string;
    name: string;
    scope: ExpensePolicyScope;
    staffGroup: 'unionized' | 'trusted' | null;
    jobGradeId: string | null;
    /** Whom it goes to, in words: «Toda la empresa», «Sindicalizados», «Gerencia · G3». */
    target: string;
    noInvoiceCap: string | null;
    /** The most a request may add up without invoice (C-17). */
    noInvoiceRequestCap: string | null;
    caps: Partial<Record<string, string>>;
    /** Whether accounting may accept a receipt over its cap for the cap, the rest the person's. */
    acceptUpToCap: boolean;
    /** The general one never is: it is the rule of whoever has no other. */
    deletable: boolean;
};

/** A category in use, to cap it in a policy. */
export type ExpensePolicyCategory = { id: string; name: string };

/** Where a request of Gastos stands. */
export type ExpenseRequestStatus =
    | 'awaiting_manager'
    | 'awaiting_accounting'
    | 'released'
    | 'in_review'
    | 'approved'
    | 'settled'
    | 'rejected'
    | 'cancelled';

/** How what was spent was paid (C-27): what the company paid with its card or its wallet is never owed to the person. */
export type ExpensePaidWith = 'own' | 'company_card' | 'company_wallet';

/**
 * A line of a request: its category and amount, and whether it is above the cap of the person's policy. What was spent
 * also says its day, what it was and what proves it (never where its files are), and whether it is deductible.
 */
export type PortalExpenseLine = {
    id: string;
    /** Estimated when an advance was asked, or what was really spent, with its receipt. */
    phase: 'estimate' | 'actual';
    /** What accounting said of what was spent: not reviewed yet, accepted or rejected. */
    status: 'pending' | 'accepted' | 'rejected';
    /** Why accounting rejected it; the person reads it. */
    rejectionReason: string | null;
    category: string;
    amount: string;
    /** Accepted up to its cap: what was recognized of it, the rest the person's; null when it counts whole or is not accepted. */
    accepted: string | null;
    exceedsPolicy: boolean;
    spentOn: string | null;
    description: string | null;
    /** Why it went past the policy, in the person's words; asked whenever it does. */
    overrunReason: string | null;
    receipts: ('xml' | 'pdf' | 'photo')[];
    deductible: boolean;
    /** How it was paid (C-27): the person's money or the advance, or by the company with its card or its wallet. */
    paidWith: ExpensePaidWith;
    /** What the SAT said of its invoice; null without an invoice or before asking. */
    sat: ExpenseSatStatus | null;
    /** The total of its invoice when the line claims only part of it. */
    invoiceTotal: string | null;
    /** What was read of its invoice, for the person in their portal; null without one. */
    invoice?: ExpenseLineInvoice | null;
};

/** A line as accounting reviews it in the panel: the cap it is held to and what it may be accepted for, if over it. */
export type ReviewExpenseLine = PortalExpenseLine & {
    /** The cap of the person's policy it is held to (the lower one without invoice); null without one. */
    cap: string | null;
    /** What it may be accepted for when over its cap and the policy allows it; null otherwise. */
    upToCap: string | null;
    /** Without invoice, under a policy with a cap per request (C-17): that cap and what the request adds up without invoice. */
    noInvoiceRequest: { cap: string; total: string } | null;
    /** When the SAT answered for its invoice, ISO 8601 in Mexico City; null before. */
    satCheckedAt: string | null;
    /** What its invoice says of taxes and payment, and the notices for accounting (C-23 to C-25); null without one. */
    taxes: ExpenseInvoiceTaxes | null;
    /** To accounting, while its review can still be undone (C-29): until which day (Y-m-d), or null without a limit. */
    undo: { until: string | null } | null;
};

/**
 * The taxes of an invoice as accounting reads them: each amount (a minus for what was withheld or discounted) with the base
 * of an IVA, how it was paid and its use, and the notices that apply, each a sentence.
 */
export type ExpenseInvoiceTaxes = {
    rows: { label: string; amount: string; base: string | null }[];
    payment: { label: string; value: string }[];
    notices: string[];
};

/** How what was spent stands against what was given of an advance, or asked of a reimbursement. */
export type ExpenseBalance = {
    base: string;
    accepted: string;
    pending: string;
    /** What would be left over, or missing when `short`. */
    rest: string;
    short: boolean;
    /** What the company paid with its card or its wallet (C-27), never set against what was given; null without any. */
    company: string | null;
    reviewed: number;
    count: number;
};

/** What was read of the CFDI of a line: who issued it (a CFDI 3.3 may not say its name), its RFC, folio fiscal and total. */
export type ExpenseLineInvoice = {
    issuer: string | null;
    rfc: string;
    uuid: string;
    total: string;
};

/** What the SAT said of the CFDI of a line. */
export type ExpenseSatStatus =
    | 'pending'
    | 'valid'
    | 'cancelled'
    | 'not_found'
    | 'unavailable';

/** A category or a project in use, to pick one. */
export type ExpenseOption = { id: string; name: string };

/** The tabs of the panel's requests: to release, to review, to pay, overdue and all. */
/** The caps without invoice of the person's policy while proving (C-17): of each expense, of the request and what is left of it. */
export type PortalNoInvoice = {
    perExpense: string | null;
    perRequest: string | null;
    left: string | null;
};

/** The caps of the person's policy as the portal asks with them (C-17): of each category and without invoice. */
export type PortalPolicy = {
    caps: Partial<Record<string, string>>;
    noInvoice: PortalNoInvoice | null;
};

export type ExpenseQueueTab =
    | 'open'
    | 'release'
    | 'review'
    | 'pay'
    | 'overdue'
    | 'all';

/** A request in the panel's list. */
export type ExpenseQueueRow = {
    id: string;
    name: string;
    kindLabel: string;
    amount: string;
    status: ExpenseRequestStatus;
    statusLabel: string;
    startsOn: string;
    endsOn: string;
    /** The day it was asked, Y-m-d. */
    askedOn: string;
    /** The last day to prove a released advance; null for the rest. */
    proofDueOn: string | null;
    /** What is paid of a reimbursement to be paid: what was accepted of it; null for the rest. */
    toPay: string | null;
};

/** One request opened in the panel. */
export type ExpenseRequestDetail = {
    id: string;
    name: string;
    kind: 'advance' | 'reimbursement';
    kindLabel: string;
    status: ExpenseRequestStatus;
    statusLabel: string;
    reason: string;
    project: string | null;
    startsOn: string;
    endsOn: string;
    askedOn: string;
    amount: string;
    /** What was released of an advance; null before. */
    released: string | null;
    /** The day it was released, Y-m-d; null before. */
    releasedOn: string | null;
    /** Where the person works: their center and their area. */
    center: string | null;
    area: string | null;
    proofDueOn: string | null;
    /** The manager who has it now; null once it left the managers. */
    approver: string | null;
    level: number;
    levels: number;
    /** What accounting accepted of what was spent on a given advance; null before it was given. */
    proven: string | null;
    /** What the person is to return of an advance waiting for it, or cancelled after its money was given. */
    owed: string | null;
    /** What the person returned of a settled advance. */
    returned: string | null;
    /** An advance past its day without its proof and not resolved yet: whoever looks reads it, not only who resolves it. */
    overdue: boolean;
    /** The day it was settled in Mexico City, Y-m-d; null before. */
    settledOn: string | null;
    /** The reimbursement of what a settled advance did not cover, and where it goes now. */
    shortfall: ExpenseShortfall | null;
    /** The advance whose shortfall this reimbursement asks for. */
    parentId: string | null;
    /** How an advance not proven by its day was resolved, as the panel says it; null for the rest. */
    overdueResolution: string | null;
    /** What is paid of a reimbursement to be paid: what was accepted of it, never what it asked for; null for the rest. */
    toPay: string | null;
};

/** The reimbursement of what an advance did not cover: who has it now and when it was asked, approved or paid. */
export type ExpenseShortfall = {
    id: string;
    amount: string;
    status: ExpenseRequestStatus;
    statusLabel: string;
    /** The manager who has it now; null once it left the managers. */
    approver: string | null;
    level: number;
    levels: number;
    /** The day it was created with the advance closed, Y-m-d in Mexico City. */
    createdOn: string;
    /** Since when whoever has it now has it, Y-m-d. */
    stepStartedOn: string;
    /** The business days of the rule in force before the next manager steps in, while a manager has it; null otherwise. */
    escalationDays: number | null;
    /** The day it was paid, Y-m-d in Mexico City; null before. */
    settledOn: string | null;
};

/** A step a request went through: a level of its managers, or accounting. */
export type ExpenseApprovalStep = {
    id: string;
    step: string;
    who: string;
    decision: 'approved' | 'rejected' | 'skipped' | 'escalated';
    decisionLabel: string;
    /** The day it was decided in Mexico City, Y-m-d. */
    decidedOn: string;
    reason: string | null;
    /** Accounting undid it (C-29): only accounting reads it, anyone else does not see the step. */
    undone: boolean;
};
