/** The tabs of Reclutamiento's settings; the first is the default. */
export type RecruitmentSettingsTab =
    | 'general'
    | 'catalogs'
    | 'emails'
    | 'process'
    | 'hiring'
    | 'careers';

/** A person marked as hiring manager: where they work, their vacancies still open, the requisitions they asked for and since when. */
export type HiringManagerRow = {
    employeeId: string;
    name: string;
    where: string;
    vacancies: number;
    requisitions: number;
    since: string;
    /** False once they left the company: the mark stays, the portal is gone with their access. */
    active: boolean;
};

/** How the company recruits, as the settings page shows it. */
export type RecruitmentSettingsData = {
    retentionMonths: number;
    talentPoolMonths: number;
    blockDays: number;
    rejectionDelayHours: number;
    offersAlwaysNeedApproval: boolean;
    /** The company's own switch; it only counts while the AI is available to it. */
    aiEnabled: boolean;
    privacyNotice: string | null;
    privacyNoticeVersion: number;
    nonDiscriminationStatement: string | null;
};

/** The icons a value of the careers page may carry (CareersValueIcon). */
export type CareersValueIcon =
    | 'shield'
    | 'growth'
    | 'time'
    | 'care'
    | 'team'
    | 'learning'
    | 'fairness'
    | 'ideas';

/** What the careers page tells candidates, as HR wrote it, and how many of its seven sections have content. */
export type CareersContent = {
    headline: string | null;
    pitch: string | null;
    facts: { value: string; label: string }[];
    values: { icon: CareersValueIcon; title: string; text: string }[];
    benefits: string[];
    steps: { title: string; text: string | null; time: string }[];
    /** Every one HR wrote; only those with `consentAt` are published. */
    testimonials: {
        id: string;
        text: string;
        name: string;
        role: string;
        tenure: string | null;
        consentAt: string | null;
    }[];
    coverUrl: string | null;
    sections: number;
    totalSections: number;
};

/** A team photo of the careers page. */
export type CareersPhoto = { id: string; caption: string; url: string };

/** A work center the careers page shows, with what candidates read of it. */
export type CareersLocationRow = {
    id: string;
    center: { value: string; label: string };
    publicAddress: string;
    howToGetThere: string | null;
    photoUrl: string | null;
};

/** The catalogs, as their addresses name them. */
export type RecruitmentCatalog = 'rejection-reasons' | 'sources';

/** A rejection reason or a source. */
export type RecruitmentCatalogEntry = {
    id: string;
    name: string;
    archived: boolean;
    /** A source the platform records on its own (careers page, internal): never renamed nor archived. */
    system: boolean;
};

export type RecruitmentEmailType =
    | 'received'
    | 'stage_changed'
    | 'interview'
    | 'rejected'
    | 'offer'
    | 'talent_pool_renewal'
    | 'data_request_answered';

/** One email to the candidates and its text. */
export type RecruitmentEmailTemplate = {
    type: RecruitmentEmailType;
    label: string;
    subject: string;
    body: string;
};

export type RecruitmentStageType =
    | 'applied'
    | 'screening'
    | 'interview'
    | 'assessment'
    | 'offer'
    | 'hired';

export type RecruitmentStage = {
    name: string;
    type: RecruitmentStageType;
    notifyCandidate: boolean;
};

/** The default pipeline and its stages in order. */
export type RecruitmentPipeline = {
    id: string;
    name: string;
    stages: RecruitmentStage[];
};

export type VacancyStatus = 'draft' | 'open' | 'paused' | 'closed';

/** The tabs of the list: open ones (paused included), drafts and closed. */
export type VacancyTab = 'open' | 'draft' | 'closed';

/** A vacancy in the list: where it is, its openings, its active applications by type of stage and what it waits for. */
export type VacancyRow = {
    id: string;
    title: string;
    status: VacancyStatus;
    where: string;
    seats: { filled: number; total: number };
    stages: Record<RecruitmentStageType, number>;
    todo: string | null;
    publishedOn: string | null;
    closedOn: string | null;
};

/** How the list is narrowed, as the server sends it back: a chosen center comes with its name. */
export type VacancyListFilters = {
    q: string;
    center: { value: string; label: string } | null;
};

export type VacancyCriterionKind = 'required' | 'preferred';

export type VacancyCriterion = {
    id: string | null;
    text: string;
    kind: VacancyCriterionKind;
};

/** A criterion as the editor holds it, with the key of its row. */
export type VacancyCriterionDraft = VacancyCriterion & { key: number };

export type VacancyQuestionType = 'text' | 'yes_no' | 'choice' | 'file';

/** A question of the vacancy; a knockout one carries the answers that pass. */
export type VacancyQuestion = {
    id: string | null;
    text: string;
    type: VacancyQuestionType;
    options: string[];
    knockout: boolean;
    knockoutAnswer: string[];
};

export type VacancyExtraStep = { title: string; time: string };

/** A vacancy as the editor opens it. One from a requisition is locked: its grade, openings and range are fixed. */
export type VacancyEditing = {
    id: string;
    title: string;
    slug: string;
    status: VacancyStatus;
    locked: boolean;
    jobGrade: { value: string; label: string } | null;
    workCenter: { value: string; label: string } | null;
    area: string | null;
    workMode: string | null;
    employmentType: string | null;
    openingsCount: number;
    salaryMin: number | null;
    salaryMax: number | null;
    salaryUnit: string | null;
    description: string | null;
    audience: string;
    aiEnabled: boolean;
    hiringManagerEmployeeId: string | null;
    interviewers: string[];
    schedule: string | null;
    contractType: string | null;
    probationDays: number | null;
    dailyTasks: string[];
    benefits: string[];
    reportsTo: string | null;
    teamSize: number | null;
    extraSteps: VacancyExtraStep[];
};

/** Who may be on the team: a hiring manager, or an interviewer of the panel or the portal. */
export type VacancyPerson = { value: string; label: string; hint?: string };

/** Everything the editor of a vacancy receives. */
export type VacancyEditorProps = {
    vacancy: VacancyEditing | null;
    criteria: VacancyCriterion[];
    questions: VacancyQuestion[];
    templates: { value: string; label: string }[];
    hiringManagers: VacancyPerson[];
    interviewers: VacancyPerson[];
    statement: string;
    careersUrl: string;
    tabulator: { dailySalary: number; grade: string } | null;
    aiAvailable: boolean;
    /** The last «Analizar vacante» of the saved vacancy; null until it is analyzed. */
    analysis: VacancyAnalysis | null;
    kits: InterviewKitStage[];
    defaultAnchors: string[];
};

/** What «Analizar vacante» found: a phrase of the vacancy with its reason (gone once HR changed it), or a gap. */
export type VacancyFinding = {
    phrase: string | null;
    message: string;
    /** The criterion it is about, if any; with `suggestion`, the rewrite the AI proposes for it. */
    criterionId: string | null;
    suggestion: string | null;
    addressed: boolean;
};

export type VacancyAnalysis = {
    analyzedAt: string;
    findings: VacancyFinding[];
};

/** A question of an interview kit: the criterion of the profile it scores and what each of the four levels means. */
export type KitQuestion = {
    id: string | null;
    criterionId: string;
    text: string;
    anchors: string[];
};

/** An interview stage of the vacancy with the questions of its kit, in their fixed order. */
export type InterviewKitStage = {
    stageId: string;
    stage: string;
    /** Fixed once a scorecard of the stage was sent: everyone scores the same questions. */
    locked: boolean;
    questions: KitQuestion[];
};

export type RequisitionStatus =
    | 'pending'
    | 'changes_requested'
    | 'approved'
    | 'rejected'
    | 'withdrawn';

/** The tabs of the queue: waiting for RH, approved, rejected, and every one (withdrawn included). */
export type RequisitionTab = 'pending' | 'approved' | 'rejected' | 'all';

/** A requisition in the queue: what was asked, by whom, why, its range and how long it has waited or how it was answered. */
export type RequisitionRow = {
    id: string;
    title: string;
    status: RequisitionStatus;
    where: string;
    requester: string;
    reason: 'new' | 'replacement';
    replaces: string | null;
    justification: string;
    salary: { min: number | null; max: number | null; unit: string | null };
    requestedOn: string;
    daysWaiting: number;
    decidedOn: string | null;
    note: string | null;
    vacancyId: string | null;
};
