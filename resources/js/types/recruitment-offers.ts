export type OfferTab = 'pending' | 'sent' | 'accepted' | 'declined' | 'all';

export type OfferStatus =
    | 'draft'
    | 'pending_approval'
    | 'approved'
    | 'sent'
    | 'accepted'
    | 'declined'
    | 'withdrawn'
    | 'superseded';

/** What «Hacer una versión nueva» starts from: the terms of the offer as they are, days as Y-m-d. */
export type OfferTermsValues = {
    salary: number;
    salaryUnit: string;
    startOn: string;
    contractType: string;
    probationDays: number;
    managementOrSpecialist: boolean;
    conditions: string;
    expiresOn: string;
    sentOn?: string | null;
    /** «Rango de la vacante: $380 a $420 al día», under the salary of «Hacer oferta»; null when the vacancy has none. */
    range?: string | null;
};

/** The offer section of a candidate's page, as the server sends it. */
export type ProfileOfferSection = {
    offer: import('./recruitment-candidate').ProfileOffer | null;
    offerId: string | null;
    /** What «Hacer oferta» starts from; null while one is in play or accepted, or the application left the process. */
    offerDraft: OfferTermsValues | null;
    canOffer: boolean;
    today: string;
    /** What «Contratar» says before hiring; null until the candidate accepts, or once the application left the process. */
    hire: ProfileHire | null;
};

/**
 * «Contratar»: the first day (Y-m-d), whether it is a move of someone who works here (no seat, no invitation), the facts of
 * the position and the seats left in the plan (null without a plan, and for a move).
 */
export type ProfileHire = {
    startOn: string;
    internal: boolean;
    /** The vacancy's area, prefilled in «Contratar»; null when it has none and RH must write it. */
    area: string | null;
    /** The sexes a hire takes, with their labels. */
    genders: { value: string; label: string }[];
    facts: { label: string; value: string }[];
    limit: import('./tenancy').PlanLimit | null;
};

export type OfferRow = {
    id: string;
    applicationId: string;
    candidateId: string;
    candidate: string;
    vacancy: string;
    /** «$21,000 al mes». */
    pay: string;
    version: number;
    startOn: string;
    status: OfferStatus;
    /** Under its state: «Vence el 30 nov», «Aceptó en su enlace el 24 nov». */
    note: string;
    hasLetter: boolean;
    terms: OfferTermsValues;
};

export type OfferVersion = {
    id: string;
    version: number;
    status: OfferStatus;
    line: string;
};

export type SelectedOffer = OfferRow & {
    /** Why it waits for «Aprobar ofertas»; null when it does not. */
    approvalReason: string | null;
    /** The onboarding file of the person hired with this offer, for whoever sees onboarding; null otherwise. */
    onboardingUrl: string | null;
    versions: OfferVersion[];
};
