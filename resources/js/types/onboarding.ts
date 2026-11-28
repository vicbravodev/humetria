/** The tabs of «Ingresos»: the files waiting for review, those still collecting, the complete ones, and all. */
export type OnboardingTab = 'review' | 'collecting' | 'complete' | 'all';

export type OnboardingFileStatus = 'collecting' | 'review' | 'complete';

export type OnboardingDocumentStatus =
    | 'pending'
    | 'uploaded'
    | 'accepted'
    | 'rejected';

/** Who a file is for, as Organization tells it; no center while a union's roster has none. */
export type OnboardingPerson = {
    name: string;
    jobTitle: string;
    center: string | null;
};

/** The required documents accepted of all the required ones, and how many wait for review. */
export type OnboardingProgress = {
    done: number;
    total: number;
    toReview: number;
};

/** «Lo que sigue» of a file: up to three names of what waits for RH, was sent back or is still owed. */
export type OnboardingNext = {
    kind: 'review' | 'rejected' | 'missing' | 'none';
    documents: string[];
    more: number;
};

export type OnboardingFileHeader = {
    id: string;
    person: OnboardingPerson;
    startsOn: string | null;
    status: OnboardingFileStatus;
    progress: OnboardingProgress;
};

export type OnboardingFileRow = OnboardingFileHeader & { next: OnboardingNext };

/** A document of a file: never what it holds, only the name of what was handed in and RH's reason when sent back. */
export type OnboardingDocumentRow = {
    id: string;
    name: string;
    required: boolean;
    status: OnboardingDocumentStatus;
    fileName: string | null;
    uploadedAt: string | null;
    rejection: { reason: string; note: string | null } | null;
};

export type DocumentRequirementRow = {
    id: string;
    name: string;
    required: boolean;
    active: boolean;
};

/** A document of «Mi ingreso», as the person sees it: what is asked, where it stands, and why RH sent it back. */
export type MyOnboardingDocument = {
    id: string;
    name: string;
    required: boolean;
    status: OnboardingDocumentStatus;
    rejection: { reason: string; note: string | null } | null;
};

export type MyBeneficiary = {
    name: string;
    relationship: string;
    percent: number;
};

/** The person's data for their contract (art. 25 fr. I) and their beneficiaries (art. 501). */
export type MyContractData = {
    maritalStatus: string | null;
    nationality: string | null;
    address: string | null;
    genderConfirmed: boolean | null;
    beneficiaries: MyBeneficiary[];
};

export type MyIdentity = {
    curp: string | null;
    rfc: string | null;
    nss: string | null;
};

export type MyOnboardingProps = {
    slug: string;
    company: string;
    startsOn: string | null;
    center: string | null;
    progress: { ready: number; total: number };
    documents: MyOnboardingDocument[];
    identity: MyIdentity;
    contract: MyContractData;
    maritalStatuses: { value: string; label: string }[];
};
