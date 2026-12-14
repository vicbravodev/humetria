/** What accounting can still undo of its decision on a request as a whole (C-29), and until which day (Y-m-d; null: no limit). */
export type ExpenseRequestUndo = {
    kind: 'payment' | 'return' | 'release' | 'rejection';
    until: string | null;
};

/** A decision of accounting it undid (C-29): what, who, when it was decided and undone, and why. Only accounting reads it. */
export type ExpenseReversal = {
    id: string;
    kind: 'receipt' | 'payment' | 'return' | 'release' | 'rejection';
    what: string;
    who: string;
    /** The day it was decided in Mexico City, Y-m-d. */
    decidedOn: string;
    /** When it was undone, ISO 8601 in Mexico City. */
    undoneAt: string;
    reason: string;
};
