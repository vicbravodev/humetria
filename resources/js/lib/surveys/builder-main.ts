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

/**
 * The definition without a main question that no longer is one, nor a goal its main question cannot take: none left, or
 * out of the range of its type (a goal of -40 on the index, once a scale is the main question).
 */
export function withValidMain(definition: SurveyDefinition): SurveyDefinition {
    const kept =
        definition.mainQuestionKey !== null && mainQuestion(definition) === null
            ? { ...definition, mainQuestionKey: null, goal: null }
            : definition;
    const range = goalRange(kept);
    const fits =
        kept.goal === null ||
        (range !== null && kept.goal >= range.min && kept.goal <= range.max);

    return fits ? kept : { ...kept, goal: null };
}
