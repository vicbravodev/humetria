/** The tabs of «Ingresos»: the files waiting for review, those still collecting, the complete ones, all of those, and the cancelled ones (whoever left before finishing), out of «Todos». */
export type OnboardingTab =
    | 'review'
    | 'collecting'
    | 'complete'
    | 'cancelled'
    | 'all';

/** Cancelled: the person left while it was still open. */
export type OnboardingFileStatus =
    | 'collecting'
    | 'review'
    | 'complete'
    | 'cancelled';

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

/** The first day of a file by its contract: whether it already came and whether it is a change of position. */
export type OnboardingFirstDay = {
    startsOn: string | null;
    started: boolean;
    move: boolean;
};

export type OnboardingFileRow = OnboardingFileHeader & { next: OnboardingNext };

/** A document of a file: never what it holds, only the name of what was handed in and RH's reason when sent back. */
export type OnboardingDocumentRow = {
    id: string;
    name: string;
    required: boolean;
    status: OnboardingDocumentStatus;
    fileName: string | null;
    /** How it can be shown in the panel; null when it can only be downloaded. */
    preview: 'image' | 'pdf' | null;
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

export type MyOnboardingProps = OnboardingFirstDay & {
    slug: string;
    company: string;
    center: string | null;
    progress: { ready: number; total: number };
    documents: MyOnboardingDocument[];
    identity: MyIdentity;
    /** The CURP read from the PDF of their «CURP» document while they have none on file: the field starts with it. */
    curpFromPdf: string | null;
    contract: MyContractData;
    contractSheet: MyContractSheet;
    maritalStatuses: { value: string; label: string }[];
};

/** The person's contract in «Mi ingreso»: to read and sign its acknowledgement once it has its ten fractions. */
export type MyContractSheet = {
    printable: boolean;
    /** «Por tiempo indeterminado»; null while RH has not said it. */
    kind: string | null;
    contract: ContractText;
    worker: string;
    /** The SHA-256 of what the contract says; null while it cannot be acknowledged. */
    sha256: string | null;
    acknowledged: boolean;
    /** Where the acknowledgement is signed (read, draw, confirm with the key), while it is asked. */
    signUrl: string | null;
    /** The person's acta of the acknowledgement in force; null without one. */
    actaUrl: string | null;
    /** Whether the person has a key in use: the acknowledgement takes one. */
    hasKey: boolean;
    /** Where the person creates their key. */
    keyUrl: string;
};

/** A fraction of the contract of art. 25 LFT: its text, or what it misses (then no text). */
export type ContractFraction = {
    number: string;
    title: string;
    body: string | null;
    missing: string | null;
};

/** The contract of art. 25 LFT as it reads today, the same for the sheet RH prints and the text the person reads. */
export type ContractText = {
    title: string;
    intro: string;
    closing: string;
    employer: string;
    center: string | null;
    fractions: ContractFraction[];
};

/** What RH writes on the contract, as it stands (RH's, or else the offer's). */
export type ContractTermsValues = {
    contractType: string | null;
    endsOn: string | null;
    probationDays: number | null;
    managementOrSpecialist: boolean;
    services: string | null;
    schedule: string | null;
    salary: string | null;
    salaryUnit: string | null;
    payDay: string | null;
    payPlace: string | null;
};

export type ContractPrintProps = {
    fileId: string;
    /** The address of its printed document; it answers only once the contract is whole. */
    printUrl: string;
    person: string;
    issuedOn: string;
    contract: ContractText & {
        printable: boolean;
        /** The first fraction missing something, and whether the person captures it in «Mi ingreso». */
        missing: { number: string; text: string; byPerson: boolean } | null;
    };
    acknowledgement: ContractAcknowledgement;
    /** How the acknowledgement in force was signed; null while none is in force. */
    acta: ContractActa | null;
    /** Where «Pedir el acuse en su portal» posts, while there is an acknowledgement to ask for. */
    requestUrl: string | null;
    terms: ContractTermsValues;
    contractTypes: { value: string; label: string }[];
    salaryUnits: { value: string; label: string }[];
};

/** Where the person's acknowledgement of their contract stands, and the day of the last one (in the company's clock). */
export type ContractAcknowledgement = {
    state: 'pending' | 'signed' | 'outdated';
    on: string | null;
};

/** The acta of the acknowledgement in force: its level, its folio and where to print it (neither before the actas). */
export type ContractActa = {
    level: string;
    folio: string | null;
    url: string | null;
};

/**
 * What the PDF of a file's «CURP» document says, next to the CURP on file: only for whoever reviews the documents.
 * `recorded` is the one on file only when it differs.
 */
export type CurpReading = {
    documentId: string;
    state: 'new' | 'matches' | 'differs' | 'photo' | 'unread';
    curp: string | null;
    recorded: string | null;
};
