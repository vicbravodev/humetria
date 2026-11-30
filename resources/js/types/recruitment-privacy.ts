export type PrivacyTab = 'open' | 'answered' | 'blocked';

/** What RH does with a request from its menu, in a dialog of the page. */
export type PrivacyAction = 'answer' | 'deliver' | 'rectify' | 'cancel';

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
    /** What they asked to correct, or the use they oppose, in their words; null for someone blocked. */
    details: string | null;
    /** Their name and phone, to correct them: only on an open rectification. */
    person: { name: string; mobile: string | null } | null;
    /** «Corregir datos»: only on an open rectification. */
    rectifyUrl: string | null;
    /** «Cancelar sus datos»: only on an open erasure or opposition of someone who does not work in the company. */
    cancelUrl: string | null;
    /** They work in the company: their data is not cancelled while they do. */
    works: boolean;
};

/** How many blocked candidates are erased on a day: never who. */
export type BlockedDay = { deletesOn: string; count: number };
