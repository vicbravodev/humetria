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
