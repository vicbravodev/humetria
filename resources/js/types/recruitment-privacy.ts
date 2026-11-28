export type PrivacyTab = 'open' | 'answered' | 'blocked';

/** One ARCO request in «Privacidad» (PrivacyPage): of someone blocked, no name nor email. */
export type DataRequestRow = {
    id: string;
    candidateId: string;
    who: string;
    email: string | null;
    kind: string;
    type: 'access' | 'rectification' | 'cancellation' | 'opposition';
    receivedOn: string;
    /** Y-m-d. */
    dueOn: string;
    answeredOn: string | null;
    /** The answer reached the person (R28): until then the request is owed and its clock runs. */
    delivered: boolean;
    /** The email of the answer never left: RH sends it again. */
    deliveryFailed: boolean;
    /** The person has no email: RH records how the answer reached them. */
    noEmail: boolean;
    exportUrl: string;
    answerUrl: string;
    resendUrl: string | null;
    deliverUrl: string | null;
};

/** How many blocked candidates are erased on a day: never who. */
export type BlockedDay = { deletesOn: string; count: number };
