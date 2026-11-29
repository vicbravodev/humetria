import type { RecruitmentStageType, VacancyStatus } from '@/types/recruitment';

/** The views of a vacancy's process: in process (the hired too), rejected and withdrawn. */
export type PipelineView = 'active' | 'rejected' | 'withdrawn';

/** What a card's next step is drawn with. */
export type PipelineNextIcon =
    | 'review'
    | 'calendar'
    | 'check'
    | 'clock'
    | 'alert'
    | 'mail'
    | 'hired'
    | 'rejected'
    | 'withdrawn';

/** One application on the board: never its CV, its answers nor the candidate's email. */
export type PipelineCard = {
    id: string;
    /** The candidate whose page the name opens. */
    candidateId: string;
    name: string;
    source: string;
    stageId: string;
    next: { text: string; icon: PipelineNextIcon };
    /** The requirements the AI says it meets, or the scorecards that came in; none without data. */
    score: { label: string; met: number; of: number } | null;
    knockout: boolean;
    days: number;
    late: boolean;
};

/** A stage of the vacancy as a lane: how many it holds, its first cards, and how many more there are. */
export type PipelineLane = {
    id: string;
    name: string;
    type: RecruitmentStageType;
    count: number;
    cards: PipelineCard[];
    more: number;
};

export type PipelineVacancy = {
    id: string;
    title: string;
    status: VacancyStatus;
    seats: { filled: number; total: number };
    place: string;
    salary: { min: number; max: number; unit: string | null } | null;
    publishedOn: string | null;
    /** When and why it closed, and how many were hired; null while it is not closed. */
    closed: PipelineClosed | null;
};

export type PipelineClosed = {
    on: string;
    reason: string | null;
    hired: number;
};

/** Those in process who failed a knockout question, whether only they are shown, and the questions that knock out. */
export type PipelineKnockout = {
    count: number;
    only: boolean;
    questions: string[];
};

/** What the board shows, as its address says: the view, the search, the knockout filter, the stage in focus and its page. */
export type PipelineQuery = {
    view: PipelineView;
    q: string;
    knockout: boolean;
    stage: string | null;
    page: number;
};
