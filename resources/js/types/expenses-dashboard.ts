import type { ExpenseSatStatus } from '@/types/expenses';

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
    /** What was proven against what was approved, in whole percent; null when nothing was approved. */
    provenPercent: number | null;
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

/**
 * The six months up to the period's last (approved, proven, gone overdue), `YYYY-MM`; the seven days up to today (advances
 * given), `YYYY-MM-DD`; and how the last month moved against the one before (percent, or how many more advances overdue),
 * null when the period is not a whole month or there is nothing to compare.
 */
export type ExpenseDashboardTrends = {
    months: {
        month: string;
        approved: ExpenseTally;
        proven: ExpenseTally;
        overdue: ExpenseTally;
    }[];
    days: { day: string; released: ExpenseTally }[];
    change: {
        approved: number | null;
        proven: number | null;
        overdue: number | null;
    };
};

/** What was proven by category, to a tenth of a percent («45.2»): the largest first, past five the rest as «Otros». */
export type ExpenseDashboardShares = {
    total: string;
    rows: { id: string; name: string; amount: string; percent: string }[];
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
