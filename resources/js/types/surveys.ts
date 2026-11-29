import type {
    ApplicationStatus,
    EntryChannel,
} from '@/lib/surveys/detail-text';
import type { SurveyMode } from '@/lib/survey-definition';

/** One survey of the list (SurveyPages::index): counts and states, never an answer. */
export type SurveyRow = {
    id: string;
    name: string;
    mode: SurveyMode;
    version: number;
    draft: boolean;
    applications: number;
    open: number;
    scheduled: number;
    owner: string | null;
    mine: boolean;
    sharedWithMe: boolean;
    shares: number;
    manageable: boolean;
    lastActivity: string | null;
};

export type SurveyTab = 'all' | 'mine' | 'shared';

/** A starting survey of Humetria. */
export type SurveyTemplate = {
    key: string;
    name: string;
    mode: SurveyMode;
    questions: number;
};

/** The survey of its detail page (SurveyPages::show). */
export type SurveyDetail = {
    id: string;
    name: string;
    mode: SurveyMode;
    modeLocked: boolean;
    /** The labels of the fields of its latest version. */
    fields: string[];
};

export type SurveyVersionRow = {
    id: string;
    number: number;
    frozen: boolean;
    frozenOn: string | null;
    questions: number;
    applications: number;
};

export type SurveyApplicationRow = {
    id: string;
    name: string;
    status: ApplicationStatus;
    entry: EntryChannel;
    dates: string;
    fields: string;
    answered: number;
    invited: number | null;
};

export type SurveyApplicationTab = 'open' | 'scheduled' | 'closed' | 'all';

/** Someone who sees a survey: who made it, then whoever it is shared with. */
export type SurveyPerson = {
    id: number;
    name: string;
    creator: boolean;
    manages: boolean;
};
