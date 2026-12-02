import type { StageState } from '@/types/dashboard';
import type { Paginated } from '@/types/demos';
import type { CareersValueIcon } from '@/types/recruitment';
import type { Seo } from '@/types/seo';

/** One of the company's values on its careers page: its icon from a closed list (CareersValueIcon). */
export type CareersPublicValue = {
    icon: CareersValueIcon;
    title: string;
    text: string;
};

export type CareersStep = { title: string; text: string | null; time: string };

/** What the company tells candidates (Ajustes › Página de empleos): a section it left empty comes empty, and is not shown. */
export type CareersPublicContent = {
    headline: string | null;
    pitch: string | null;
    cover: string | null;
    facts: { value: string; label: string }[];
    values: CareersPublicValue[];
    benefits: string[];
    photos: { url: string; caption: string }[];
    testimonials: {
        text: string;
        name: string;
        role: string;
        tenure: string | null;
    }[];
    steps: CareersStep[];
};

/** A vacancy as its card on the job board shows it. */
export type CareersCard = {
    title: string;
    url: string;
    area: string | null;
    where: string | null;
    mode: string | null;
    schedule: string | null;
    pay: string | null;
    publishedOn: string | null;
};

export type CareersOption = { value: string; label: string };

export type CareersFilters = {
    q: string;
    center: string;
    area: string;
    mode: string;
};

/** What the filters offer: only the centers, areas and modes some open vacancy has (short lists, never records). */
export type CareersBoardOptions = {
    centers: CareersOption[];
    areas: CareersOption[];
    modes: CareersOption[];
};

export type CareersBoardProps = {
    seo: Seo;
    company: string;
    page: CareersPublicContent;
    vacancies: Paginated<CareersCard>;
    openCount: number;
    filters: CareersFilters;
    options: CareersBoardOptions;
    statement: string;
    privacyNotice: string | null;
};

/** A question of the vacancy's form, as RH wrote it. */
export type CareersQuestion = {
    id: string;
    text: string;
    type: 'text' | 'yes_no' | 'choice' | 'file';
    options: string[];
};

/** What the vacancy's form asks (applying is sent by Tarea 13). */
export type CareersApplyForm = {
    /** The signed ticket of this page, sent back with the form in place of a session's forgery token. */
    ticket: string;
    questions: CareersQuestion[];
    sources: CareersOption[];
    /** «2 años»: how long the talent pool keeps the data; null while recruitment was never set up. */
    talentPool: string | null;
    ai: boolean;
};

export type CareersVacancy = {
    title: string;
    area: string | null;
    publishedOn: string | null;
    openings: number;
    summary: string | null;
    facts: {
        salary: string | null;
        salaryUnit: string | null;
        place: string | null;
        schedule: string | null;
        mode: string | null;
        contract: string | null;
    };
    dailyTasks: string[];
    required: string[];
    desirable: string[];
    benefits: string[];
    where: {
        photo: string | null;
        address: string | null;
        howToGetThere: string | null;
        reportsTo: string | null;
        team: string | null;
    } | null;
    steps: CareersStep[];
    url: string;
};

export type CareersVacancyProps = {
    seo: Seo;
    company: string;
    boardUrl: string;
    cover: string | null;
    vacancy: CareersVacancy;
    share: { whatsapp: string };
    form: CareersApplyForm;
    statement: string;
    privacyNotice: string | null;
};

export type CareersClosedProps = {
    company: string;
    title: string;
    boardUrl: string;
};

/** One application as its candidate follows it (board estado-candidato): its stage in their words, never the company's. */
export type CandidateApplication = {
    id: string;
    vacancy: string;
    state: 'active' | 'withdrawn' | 'ended' | 'hired';
    stage: string;
    step: number;
    stages: StageState[];
    message: string;
    withdrawUrl: string | null;
    offer: CandidateOffer | null;
};

export type CandidateOffer = {
    version: number;
    sentOn: string | null;
    /** «30 de noviembre de 2026 a las 23:59». */
    expiresAt: string | null;
    state: 'open' | 'expired' | 'accepted' | 'declined';
    answeredOn: string | null;
    terms: { label: string; value: string }[];
    /** Only while the person may still answer it. */
    acceptUrl: string | null;
    declineUrl: string | null;
};

export type CandidateStatusProps = {
    company: string;
    applications: CandidateApplication[];
    /** The latest request of each ARCO kind still owed to them, by kind. */
    dataRequests: Record<
        DataRequestKind,
        { receivedOn: string; dueOn: string } | null
    >;
    opposesAi: boolean;
    dataRequestDays: number;
    talentPool: {
        until: string;
        renewUrl: string;
        leaveUrl: string;
        erasesAtEnd: boolean;
    } | null;
    /** The day they left the talent pool, while they are out of it. */
    talentPoolLeftOn: string | null;
    /** Whether they have a mobile (never which) and accept the notices by WhatsApp. */
    whatsApp: { hasMobile: boolean; given: boolean; url: string };
    urls: { data: string; ai: string };
};

export type CandidateLinkExpiredProps = {
    company: string;
    requestUrl: string;
};

/** The ARCO rights a candidate exercises from their link (C-09). */
export type DataRequestKind =
    | 'access'
    | 'rectification'
    | 'cancellation'
    | 'opposition';
