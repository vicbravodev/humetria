/** The tabs of Reclutamiento's settings; the first is the default. */
export type RecruitmentSettingsTab =
    | 'general'
    | 'catalogs'
    | 'emails'
    | 'process';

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
