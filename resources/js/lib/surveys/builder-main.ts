import { mainQuestion } from '@/lib/survey-definition';
import type { Question, SurveyDefinition } from '@/lib/survey-definition';
import { questionNumbers } from '@/lib/surveys/builder-numbers';

/**
 * «Indicador principal»: the question the results lead with (a recommendation, scale or matrix; null is the first
 * recommendation) and its optional goal, on the index from -100 to 100 or a favorable share from 0 to 100.
 */
export type MainCandidate = {
    key: string;
    number: number | null;
    title: string;
    type: Question['type'];
};

const MAIN_TYPES: ReadonlySet<Question['type']> = new Set([
    'recommend',
    'scale',
    'matrix',
]);

export function mainCandidates(definition: SurveyDefinition): MainCandidate[] {
    const numbers = questionNumbers(definition);

    return definition.sections
        .flatMap((section) => section.questions)
        .filter((question) => MAIN_TYPES.has(question.type))
        .map(({ key, title, type }) => ({
            key,
            number: numbers[key] ?? null,
            title,
            type,
        }));
}

export function setMainQuestion(
    definition: SurveyDefinition,
    mainQuestionKey: string | null,
): SurveyDefinition {
    return { ...definition, mainQuestionKey };
}

export function setGoal(
    definition: SurveyDefinition,
    goal: number | null,
): SurveyDefinition {
    return { ...definition, goal };
}

/** What the goal may be for the main question as it stands; null without a main question. */
export function goalRange(
    definition: SurveyDefinition,
): { min: number; max: number; index: boolean } | null {
    const main = mainQuestion(definition);
    if (main === null) {
        return null;
    }

    return main.type === 'recommend'
        ? { min: -100, max: 100, index: true }
        : { min: 0, max: 100, index: false };
}

/** The error of a goal out of the range of its main question, as the server words it; null when it holds. */
export function goalError(definition: SurveyDefinition): string | null {
    const range = goalRange(definition);
    const goal = definition.goal;
    if (
        range === null ||
        goal === null ||
        (goal >= range.min && goal <= range.max)
    ) {
        return null;
    }

    return range.index
        ? 'La meta del índice va de -100 a 100.'
        : 'La meta va de 0 a 100 % favorable.';
}

/**
 * The definition after a change, without a main question that no longer is one. Only when the main question itself
 * changes (another one, another type, or none left) does a goal it cannot take go away; a goal typed out of range stays,
 * with its error, for the person to fix.
 */
export function withValidMain(
    before: SurveyDefinition,
    definition: SurveyDefinition,
): SurveyDefinition {
    const kept =
        definition.mainQuestionKey !== null && mainQuestion(definition) === null
            ? { ...definition, mainQuestionKey: null, goal: null }
            : definition;
    const drop =
        kept.goal !== null &&
        mainChanged(before, kept) &&
        (mainQuestion(kept) === null || goalError(kept) !== null);

    return drop ? { ...kept, goal: null } : kept;
}

/** Whether the main question is another one, or of another type, after a change. */
function mainChanged(
    before: SurveyDefinition,
    after: SurveyDefinition,
): boolean {
    const was = mainQuestion(before);
    const now = mainQuestion(after);

    return was?.key !== now?.key || was?.type !== now?.type;
}

/** What «Indicador principal» says under the goal: its range, or why there is no main question. */
export function goalHint(definition: SurveyDefinition): string {
    const range = goalRange(definition);
    if (range === null) {
        return 'Agrega una pregunta de recomendación, escala o matriz para tener indicador principal.';
    }

    return range.index
        ? 'La meta del índice de recomendación va de -100 a 100.'
        : 'La meta es el % favorable (4 y 5), de 0 a 100.';
}

/** The errors of «Indicador principal»: the goal's own range, checked as it is typed, and those of the last save. */
export function mainErrors(
    definition: SurveyDefinition,
    saved: readonly string[] | undefined,
): string[] {
    const typed = goalError(definition);

    return [...new Set([...(typed === null ? [] : [typed]), ...(saved ?? [])])];
}
