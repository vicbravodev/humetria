import type { QuestionType } from '@/lib/survey-definition';
import type {
    ApplicationStatus,
    EntryChannel,
} from '@/lib/surveys/detail-text';

/** What one question of a survey says (Surveys\Support\Results\QuestionResult): hidden means every figure is null. */
export type SurveyQuestionResult = {
    key: string;
    type: QuestionType;
    title: string;
    wordingChanged: boolean;
    hidden: boolean;
    base: number | null;
    options: { label: string; count: number; pct: number }[] | null;
    favorable: number | null;
    matrix: { row: string; distribution: number[]; favorable: number }[] | null;
    recommend: {
        score: number;
        promoters: number;
        passives: number;
        detractors: number;
    } | null;
    textCount: number | null;
    /** Under a cut: the groups this question shows, by name. */
    groups:
        | { id: string; name: string | null; result: SurveyQuestionResult }[]
        | null;
    hasHiddenGroups: boolean;
    /** Under a cut: every group invited that this question does not show, by name only (never what they hold). */
    hiddenGroups: { id: string; name: string | null }[];
    /** Under a cut: whether the application invited people with no group, never shown (as «Otros grupos»); the same on every question. */
    restHidden: boolean;
    /** In a sum: how many of its applications entered this question, of how many. */
    applications: { entered: number; of: number } | null;
};

export type SurveyCut = 'work_center' | 'area' | 'tenure_band';

type FindingBase = {
    impact: 'high' | 'medium' | 'low';
    /** The question (or matrix row) it speaks of, as the survey names it. */
    subject: string;
    /** Whether the subject is the main question read as its index (a recommendation): its figures are points, not %. */
    index: boolean;
};

/** One of «Lo que dicen los datos» (Surveys\Support\Results\Finding): its figures, written by findingText(). */
export type SurveyFinding = FindingBase &
    (
        | {
              type: 'strength' | 'opportunity';
              numbers: { favorable: number; average: number };
          }
        | {
              type: 'change';
              numbers: { from: number; to: number; difference: number };
          }
        | {
              type: 'gap';
              numbers: {
                  high: number;
                  low: number;
                  difference: number;
                  highGroup: string;
                  lowGroup: string;
              };
          }
        | {
              type: 'distinguishes';
              numbers: {
                  promoters: number;
                  detractors: number;
                  difference: number;
              };
          }
    );

export type SurveyQuadrant =
    | 'improve_first'
    | 'maintain'
    | 'watch'
    | 'secondary';

/** «Qué atender primero»: each item by its favorable share and its weight on the main question. */
export type SurveyPriorityMatrix = {
    average: number;
    medianWeight: number;
    points: {
        label: string;
        favorable: number;
        weight: number;
        quadrant: SurveyQuadrant;
    }[];
};

export type SurveyMainIndicator = {
    title: string;
    type: 'recommend' | 'scale' | 'matrix';
    value: number;
    goal: number | null;
    status: 'below' | 'met' | null;
    delta: number | null;
};

export type SurveyResultsSummary = {
    participation: { answered: number; expected: number | null };
    main: SurveyMainIndicator | null;
    favorable: { value: number; delta: number | null } | null;
    comments: { count: number; floor: number };
};

export type SurveyResultsApplication = {
    id: string;
    name: string;
    status: ApplicationStatus;
    entry: EntryChannel;
    closesOn: string;
    fields: { key: string; label: string; value: string }[];
};

export type SurveyTrendPoint = {
    name: string;
    closesOn: string;
    /** The main indicator in that application alone; null where it is protected. */
    value: number | null;
};

export type SurveyField = { key: string; label: string };

/** A respondent of an identified application, with every answer written out. */
export type SurveyRespondent = {
    id: string;
    name: string;
    where: string | null;
    /** Null for whoever has not answered yet. */
    submittedOn: string | null;
    answers: { key: string; title: string; value: string | null }[];
};

/** The props of surveys/results: the results of one application, or of the sum of the applications with one value of a field. */
export type SurveyResultsPage = {
    survey: { id: string; name: string; mode: 'anonymous' | 'identified' };
    scope:
        | { kind: 'application'; application: SurveyResultsApplication }
        | {
              kind: 'pool';
              field: SurveyField | null;
              value: string | null;
              fields: SurveyField[];
              applications: { id: string; name: string }[];
          };
    /** Whether there is anything to read: an anonymous application only once it closed. */
    available: boolean;
    minGroup: number;
    /** No minimum per group (1): nothing is hidden, and no text may promise it. */
    minGroupWarning: boolean;
    floors: { recommend: number; comments: number };
    /** Whether the application may be cut (anonymous, by roster), and the cut on screen. */
    cuts: boolean;
    cut: SurveyCut | null;
    can: { respondents: boolean; manage: boolean };
    builderVersionId: string | null;
    /** The question the results lead with. */
    mainKey: string | null;
    summary: SurveyResultsSummary | null;
    /** The application before this one, the findings compare with. */
    previous: string | null;
    findings: SurveyFinding[];
    matrix: SurveyPriorityMatrix | null;
    questions: SurveyQuestionResult[];
    /** A sum: the main indicator application by application, with its goal. */
    trend: {
        type: 'recommend' | 'scale' | 'matrix';
        goal: number | null;
        points: SurveyTrendPoint[];
    } | null;
};
