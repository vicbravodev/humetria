/** The tabs of the settings of Gastos. */
export type ExpenseSettingsTab = 'rules' | 'centers' | 'approvers';

/** The rules of Gastos for the whole company; the threshold in pesos as the form shows it, or null for none. */
export type ExpenseSettingData = {
    approvalLevels: number;
    threshold: string | null;
    escalationBusinessDays: number;
    proofBusinessDays: number;
    blockOpenAdvances: boolean;
};

/** A work center in use and whether Gastos is on there. */
export type ExpenseCenterRow = { id: string; name: string; enabled: boolean };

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
    caps: Partial<Record<string, string>>;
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

/** A request of the person in their portal; its amount in pesos as the form writes it («4200.50»). */
export type PortalExpenseRequest = {
    id: string;
    kind: 'advance' | 'reimbursement';
    kindLabel: string;
    startsOn: string;
    endsOn: string;
    amount: string;
    status: ExpenseRequestStatus;
    statusLabel: string;
};

/** One request of the person, opened: its reason, its project and who has it (none once it left the managers). */
export type PortalExpenseDetail = PortalExpenseRequest & {
    reason: string;
    project: string | null;
    approver: string | null;
    /** What the person is to return of an advance waiting for it, or cancelled after its money was given. */
    returned: string | null;
    /** What was given of an advance, and the day to prove it by; null before its money was given. */
    released: string | null;
    proofDueOn: string | null;
    /** Past its day without its proof (or with a rejected receipt not replaced), and nobody resolved it yet. */
    overdue: boolean;
};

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
    exceedsPolicy: boolean;
    spentOn: string | null;
    description: string | null;
    receipts: ('xml' | 'pdf' | 'photo')[];
    deductible: boolean;
    /** What the SAT said of its invoice; null without an invoice or before asking. */
    sat: ExpenseSatStatus | null;
    /** The total of its invoice when the line claims only part of it. */
    invoiceTotal: string | null;
    /** What was read of its invoice, for the person in their portal; null without one. */
    invoice?: ExpenseLineInvoice | null;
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

/** A category or a project in use, to pick one. */
export type ExpenseOption = { id: string; name: string };

/** The tabs of the panel's requests: to release, to review, to pay, overdue and all. */
export type ExpenseQueueTab = 'release' | 'review' | 'pay' | 'overdue' | 'all';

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
    /** The reimbursement of what a settled advance did not cover. */
    shortfall: { id: string; amount: string } | null;
    /** The advance whose shortfall this reimbursement asks for. */
    parentId: string | null;
    /** How an advance not proven by its day was resolved, as the panel says it; null for the rest. */
    overdueResolution: string | null;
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
};

/** A count and what it adds up to, as the form shows it («1500.50»). */
export type ExpenseTally = { count: number; amount: string };

/** What narrows the dashboard: a period of days, Y-m-d, and a center, an area, a person, a category and a project. */
export type ExpenseDashboardFilters = {
    from: string;
    to: string;
    center: { value: string; label: string } | null;
    area: { value: string; label: string } | null;
    person: { value: string; label: string } | null;
    category: string | null;
    project: string | null;
};

/** The numbers of the dashboard: approved and proven in the period, and the advances as they stand today. */
export type ExpenseDashboardSummary = {
    approved: ExpenseTally;
    proven: ExpenseTally;
    nonDeductible: string;
    /** The part of what was proven that is not deductible, in whole percent; null when nothing was proven. */
    nonDeductiblePercent: number | null;
    exceeding: number;
    open: ExpenseTally;
    toReturn: ExpenseTally;
    overdue: ExpenseTally;
    cfdiCancelled: number;
    cfdiNotFound: number;
};

/** What was proven by a center, an area, a person, a category or a project: the five largest. */
export type ExpenseDashboardGroup = {
    key: 'centers' | 'areas' | 'people' | 'categories' | 'projects';
    title: string;
    rows: { id: string; name: string; amount: string; count: number }[];
};

/** An actual line of the period, in the dashboard's list. */
export type ExpenseDashboardLine = {
    id: string;
    requestId: string;
    name: string;
    category: string;
    project: string | null;
    /** The day it was spent, Y-m-d. */
    spentOn: string;
    amount: string;
    status: 'pending' | 'accepted' | 'rejected';
    deductible: boolean;
    exceedsPolicy: boolean;
    sat: ExpenseSatStatus | null;
};
