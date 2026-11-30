import type {
    ProfileEvaluation,
    ProfileScorecard,
    ProfileVerdict,
} from './recruitment-candidate';
import type { RequisitionStatus, VacancyStatus } from './recruitment';

/** The next interview of the boss that waits for their scorecard: for which vacancy, when and where; never who. */
export type HiringNextInterview = {
    applicationId: string;
    vacancyTitle: string;
    when: string;
    location: string | null;
};

/** One vacancy of the boss: how many are in the process, its openings filled and the scorecards that wait for them. */
export type HiringVacancyRow = {
    id: string;
    title: string;
    status: VacancyStatus;
    candidates: number;
    openings: number;
    filled: number;
    pending: number;
};

/** What the boss wrote in a requisition, to send it again once RH asked for a change. */
export type HiringRequisitionForm = {
    jobTitle: string;
    openingsCount: number;
    reason: 'new' | 'replacement';
    justification: string;
};

/** A requisition the boss asked for, with what RH answered or asked to change. */
export type HiringRequisitionRow = {
    id: string;
    title: string;
    openings: number;
    status: RequisitionStatus;
    requestedOn: string;
    decidedOn: string | null;
    note: string | null;
    form: HiringRequisitionForm | null;
};

/** A candidate of one of the boss's vacancies: name, stage, when they applied and whether their scorecard waits. */
export type HiringCandidateRow = {
    applicationId: string;
    name: string;
    stage: string;
    appliedOn: string;
    waitsForMe: boolean;
};

/** One candidate as the boss reads them to interview: never contact data, the CV text nor other applications. */
export type HiringCandidate = {
    applicationId: string;
    name: string;
    vacancyId: string;
    vacancyTitle: string;
    stage: string;
    interview: {
        when: string;
        location: string | null;
        meetingUrl: string | null;
    } | null;
    cv: { name: string } | null;
    answers: { question: string; answer: string }[];
    ai: {
        met: number;
        of: number;
        criteria: { text: string; verdict: ProfileVerdict }[];
    } | null;
    evaluation: ProfileEvaluation | null;
    scorecards: ProfileScorecard[];
};

/** A vacancy in «Vacantes internas» of the person's portal (InternalVacancies): open for the company's people, or one they applied to. */
export type InternalVacancyRow = {
    id: string;
    title: string;
    kind: string;
    open: boolean;
    where: string | null;
    pay: string | null;
    description: string | null;
    /** An AI helps RH read the CVs, and the person has an email to oppose it from their personal link. */
    ai: boolean;
    applied: { on: string; note: string } | null;
};
