/** A person in the list of balances: days only, never an amount. */
export type LeaveBalanceRow = {
    id: string;
    name: string;
    /** False for who left. */
    active: boolean;
    /** The name of the policy their vacations follow; «Ley» when the company has none for them. */
    policy: string;
    /** What they can still ask for; below zero when they were given days in advance. */
    available: number;
    waiting: number;
    /** The days they were given in advance. */
    advanced: number;
    /** The days given in the periods that still hold days: the whole the bar measures; null when not known. */
    granted: number | null;
    /** Y-m-d: when their next period starts; null while they have no start date. */
    nextAnniversary: string | null;
    /** An annual statement of theirs waits for their confirmation. */
    statementPending: boolean;
    /** They have a key of their own: they need no access link. */
    hasKey: boolean;
};

/** For someone with no period yet: when the first comes, and since when the company counts, if more was owed before. */
export type LeaveFirstPeriod = {
    /** Y-m-d. */
    on: string;
    /** Y-m-d; null when nothing could be owed from before. */
    owedBefore: string | null;
};
