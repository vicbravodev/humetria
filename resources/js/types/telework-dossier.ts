import type { RowStateValue } from './telework-center';
import type { WorkplaceStatusValue } from './telework';

export type DossierHeader = {
    legalName: string;
    rfc: string;
    workCenter: string;
    address: string;
    /** Y-m-d, in the company's time zone. */
    generatedOn: string;
    generatedBy: string;
};

export type DossierRow = {
    numeral: string;
    label: string;
    state: RowStateValue;
    stateLabel: string;
    detail: string | null;
};

/** The active people of the roster; the three personal fields come only for whoever manages NOM-037. */
export type DossierPerson = {
    name: string;
    /** 5.1 b), as the list words it: «Mujer», «Hombre» or «Otro». */
    gender: string;
    jobTitle: string;
    /** 5.1 e): the profile of the job, besides its title. */
    jobProfile: string | null;
    /** 5.1 d): the activities the person carries out in telework. */
    activities: string | null;
    percentage: number;
    startedOn: string | null;
    maritalStatus?: string | null;
    contactPhone?: string | null;
    homeAddress?: string | null;
};

export type DossierWorkplace = {
    person: string;
    status: WorkplaceStatusValue;
    statusLabel: string;
    review: {
        decidedOn: string;
        decision: string;
        method: string;
        validUntil: string | null;
        /** How many answers of the checklist behind the decision were the unfavorable one; null without a checklist. */
        unfavorable: number | null;
        /** What the Comisión wrote when it decided. */
        note: string;
    } | null;
};

export type DossierChecklist = {
    version: number;
    publishedOn: string | null;
    gaps: { section: number; requirements: string[] }[];
};

export type DossierDocument = {
    numeral: string | null;
    kind: string;
    version: number;
    publishedOn: string;
    coveredItems: string[];
    missingItems: string[];
    acknowledgements: { acknowledged: number; expected: number } | null;
    href: string;
};

export type DossierEquipment = {
    person: string;
    received: number;
    refused: number;
    pending: number;
    lastDeliveredOn: string | null;
    /** RH's reason for handing nothing: it does not cover 5.7, it is shown for the authority to read. */
    noEquipmentReason: string | null;
};

export type DossierTraining = {
    heldOn: string;
    modality: string;
    topics: string[];
    attendees: number;
};

export type DossierOverdue = { person: string; dueOn: string };

export type DossierNotices = {
    byKind: { label: string; count: number }[];
    reviewed: number;
    pending: number;
};

export type DossierCommittee = {
    constitutedOn: string;
    members: string[];
    actHref: string | null;
};

/** Photos and answers are only counted: the dossier may leave the system. */
export type DossierEvidence = {
    checklists: number;
    photos: number;
    href: string;
};

/** Every block of evidence of the dossier, by the data it reads. */
export type DossierData = {
    roster: DossierPerson[];
    workplaces: DossierWorkplace[];
    checklist: DossierChecklist | null;
    documents: DossierDocument[];
    equipment: DossierEquipment[];
    trainings: DossierTraining[];
    overdue: DossierOverdue[];
    notices: DossierNotices;
    committee: DossierCommittee | null;
    evidence: DossierEvidence;
};
