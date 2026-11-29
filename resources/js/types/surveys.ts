import type {
    ApplicationStatus,
    EntryChannel,
} from '@/lib/surveys/detail-text';
import type {
    Question,
    SurveyDefinition,
    SurveyMode,
} from '@/lib/survey-definition';

/** One survey of the list (SurveyPages::index): counts and states, never an answer. */
export type SurveyRow = {
    id: string;
    name: string;
    mode: SurveyMode;
    version: number;
    /** Its latest version, the one «Editar preguntas» opens; null before it has any. */
    versionId: string | null;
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

/** What the editor of one type of question gets: the question, whether it is only read, and how to change it. */
export type QuestionBodyProps = {
    question: Question;
    readOnly: boolean;
    identified: boolean;
    change: (change: (question: Question) => Question) => void;
    renameOption: (index: number, text: string) => void;
};

/** What every part of the builder shares: how to change the definition, the errors of the last save by key, and whether it is only read. */
export type BuilderScope = {
    apply: (change: (definition: SurveyDefinition) => SurveyDefinition) => void;
    errors: Record<string, string[]>;
    /** The rules the last change took away on its own, by section, with why. */
    dropped: Record<string, string>;
    readOnly: boolean;
    identified: boolean;
};

/** The survey and the version the builder opens (SurveyPages::builder). */
export type BuilderSurvey = {
    id: string;
    name: string;
    mode: SurveyMode;
    modeLocked: boolean;
};

export type BuilderVersion = {
    id: string;
    number: number;
    frozen: boolean;
    frozenOn: string | null;
    latest: boolean;
    definition: SurveyDefinition;
};

/** A field of the version a new application applies (ApplicationPages::create). */
export type NewApplicationField = {
    key: string;
    label: string;
    required: boolean;
};

/** The survey a page of one of its applications belongs to. */
export type ApplicationSurvey = {
    id: string;
    name: string;
    mode: SurveyMode;
};
