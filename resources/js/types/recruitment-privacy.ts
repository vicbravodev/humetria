export type PrivacyTab = 'open' | 'answered' | 'blocked';

/** One ARCO request in «Privacidad» (PrivacyPage): of someone blocked, no name nor email. */
export type DataRequestRow = {
    id: string;
    candidateId: string;
    who: string;
    email: string | null;
    kind: string;
    receivedOn: string;
    /** Y-m-d. */
    dueOn: string;
    answeredOn: string | null;
    exportUrl: string;
    answerUrl: string;
};

/** How many blocked candidates are erased on a day: never who. */
export type BlockedDay = { deletesOn: string; count: number };
