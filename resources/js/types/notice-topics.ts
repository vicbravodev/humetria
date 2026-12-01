/** What a notice is about (Tenancy's NoticeTopic). */
export type NoticeTopicKey =
    | 'attendance'
    | 'leave'
    | 'expenses'
    | 'approvals'
    | 'documents'
    | 'survey_results'
    | 'wellbeing'
    | 'onboarding'
    | 'recruitment'
    | 'survey_invitations';

/** A topic of «Avisos» in Canales: what the owner decided, its approximate cost a month and how many people muted it (a count, never who). */
export type NoticeTopicRow = {
    topic: NoticeTopicKey;
    label: string;
    whatsAppEnabled: boolean;
    personCanMute: boolean;
    /** Whether the topic lets a person mute it at all; the rest carry a legal deadline or a decision. */
    personMayMute: boolean;
    /** What its WhatsApp messages accepted in the last 30 days cost, in millionths of the currency; null without one. */
    monthlyCostMicros: number | null;
    mutedCount: number;
};

/** The topics «Mis avisos» shows the person: all but the candidates' and the survey invitations (the company's alone). */
export type PortalNoticeTopicKey = Exclude<
    NoticeTopicKey,
    'recruitment' | 'survey_invitations'
>;

/** A topic of «Mis avisos» in the person's portal: what they muted on WhatsApp and whether they may (the company's choice too). */
export type NoticePreference = {
    topic: PortalNoticeTopicKey;
    label: string;
    muted: boolean;
    canMute: boolean;
};
