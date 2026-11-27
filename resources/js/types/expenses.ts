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
};

/** A category in use, to cap it in a policy. */
export type ExpensePolicyCategory = { id: string; name: string };
