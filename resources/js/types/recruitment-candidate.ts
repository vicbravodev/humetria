import type { RecruitmentStageType } from '@/types/recruitment';

/** The page of one candidate in the panel (CandidateProfile): never the text of a CV, a file path nor scorecard notes. */
export type ProfileCandidate = {
    id: string;
    name: string;
    /** Null only for a person of the company who has none. */
    email: string | null;
    mobile: string | null;
    linkedinUrl: string | null;
    internal: boolean;
};

/** Closed: the vacancy closed while it was still in process. */
export type ProfileDisposition =
    | 'active'
    | 'rejected'
    | 'withdrawn'
    | 'hired'
    | 'closed';

/** The application the page is about: its vacancy, where it is and the next stage it can be moved to by hand. */
export type ProfileFocus = {
    id: string;
    vacancyId: string;
    vacancyTitle: string;
    stage: string;
    stageType: RecruitmentStageType | null;
    disposition: ProfileDisposition;
    appliedOn: string;
    source: string;
    nextStage: { id: string; name: string } | null;
};

export type ProfileApplication = {
    id: string;
    vacancyTitle: string;
    stage: string;
    disposition: ProfileDisposition;
    appliedOn: string;
    current: boolean;
};

export type ProfileMoment = { when: string; what: string; who: string };

export type ProfileAnswer = {
    question: string;
    answer: string;
    fileId: string | null;
};

export type ProfileCv = {
    id: string;
    name: string;
    bytes: number;
    uploadedOn: string;
    readable: boolean;
};

/** Whether «Evaluar con IA» can run for the application in focus, or why not. */
export type ProfileAiAssess =
    | 'ready'
    | 'off'
    | 'opposed'
    | 'notice'
    | 'unreadable';

export type ProfileVerdict = 'meets' | 'partial' | 'does_not_meet' | 'no_data';

/** The latest reading of the AI, criterion by criterion: a starting point, never a decision. */
export type ProfileAi = {
    when: string;
    model: string;
    requestedBy: string;
    met: number;
    of: number;
    partial: number;
    notMet: number;
    noData: number;
    criteria: {
        text: string;
        kind: 'required' | 'preferred';
        verdict: ProfileVerdict;
        quote: string | null;
    }[];
};

export type ProfileScorecard = {
    who: string;
    stage: string;
    recommendation: 'strong_no' | 'no' | 'yes' | 'strong_yes';
    average: number | null;
    /** For RH: only to its author and to whoever is not on the interview (ruling R21). */
    notes: string | null;
};

export type ProfileOffer = {
    version: number;
    status: string;
    salaryCents: number;
    salaryUnit: string;
    startOn: string;
};

export type ProfileConsent = {
    purpose: 'process' | 'talent_pool' | 'ai_assessment_notice' | 'whatsapp';
    version: number;
    givenOn: string;
    revoked: boolean;
};

/** Whether the AI may read the CV, what the person consented to, and their ARCO requests still open. */
export type ProfilePrivacy = {
    ai: 'allowed' | 'opposed' | 'pending';
    consents: ProfileConsent[];
    requests: {
        id: string;
        type: 'access' | 'rectification' | 'cancellation' | 'opposition';
        dueOn: string;
    }[];
};

/** An interview of the application in focus, in the company's clock: also the fields «Cambiar fecha» starts from. */
export type ProfileInterview = {
    id: string;
    stage: string;
    when: string;
    date: string;
    starts: string;
    ends: string;
    location: string | null;
    meetingUrl: string | null;
    upcoming: boolean;
    /** Each interviewer and where their scorecard stands for whoever looks: hidden until they send theirs. */
    interviewers: { name: string; status: 'pending' | 'shown' | 'hidden' }[];
};

/** A question of a kit as whoever interviews scores it: the criterion, what is asked and the anchor of each level. */
export type ScorecardQuestion = {
    id: string;
    criterion: string;
    text: string;
    anchors: string[];
};

/** «Dar mi evaluación»: the interview the viewer has yet to score and the questions of its kit. */
export type ProfileEvaluation = {
    interviewId: string;
    title: string;
    questions: ScorecardQuestion[];
};

/** What «Agendar entrevista» offers: the interview stages of the vacancy and who of its team may interview. */
export type ProfileScheduling = {
    stageId: string | null;
    stages: { value: string; label: string }[];
    team: { value: string; label: string; hint: string }[];
};
