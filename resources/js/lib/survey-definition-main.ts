import type { Question } from '@/lib/survey-definition-question';
import { MALFORMED } from '@/lib/survey-definition-raw';
import type { Issues } from '@/lib/survey-definition-raw';
import type { Section } from '@/lib/survey-definition-section';

/**
 * Mirror of SurveyDefinition's main question and goal: a recommendation, scale or matrix (by default the first
 * recommendation), and a goal on its scale: the index from -100 to 100, or a favorable share from 0 to 100. A definition
 * saved before they existed reads both as null.
 */
export type Main = { mainQuestionKey: string | null; goal: number | null };

const MAIN_TYPES: ReadonlySet<Question['type']> = new Set([
    'recommend',
    'scale',
    'matrix',
]);

/** The main question among these: the one with `key`, or the first recommendation when it is null; null without either. */
export function resolveMain(
    questions: readonly Question[],
    key: string | null,
): Question | null {
    return (
        questions.find((question) =>
            key === null
                ? question.type === 'recommend'
                : question.key === key && MAIN_TYPES.has(question.type),
        ) ?? null
    );
}

function goalIssue(goal: number, main: Question | null): string | null {
    if (main === null) {
        return 'Elige la pregunta principal antes de la meta.';
    }
    if (main.type === 'recommend') {
        return goal < -100 || goal > 100
            ? 'La meta del índice va de -100 a 100.'
            : null;
    }

    return goal < 0 || goal > 100 ? 'La meta va de 0 a 100 % favorable.' : null;
}

/** The key of the main question as chosen and that question, or null (its issue added) when it does not hold. */
function chosenMain(
    key: unknown,
    sections: readonly Section[],
    issues: Issues,
): { key: string | null; main: Question | null } | null {
    if (key !== null && typeof key !== 'string') {
        issues.set('mainQuestionKey', MALFORMED);

        return null;
    }
    const main = resolveMain(
        sections.flatMap((section) => section.questions),
        key,
    );
    if (key !== null && main === null) {
        issues.set(
            'mainQuestionKey',
            'Elige una pregunta de recomendación, escala o matriz.',
        );

        return null;
    }

    return { key, main };
}

/** The goal when it is a whole number, with its issue added when it does not hold for the main question. */
function checkedGoal(
    goal: unknown,
    main: Question | null,
    issues: Issues,
): number | null {
    const whole = typeof goal === 'number' && Number.isInteger(goal);
    const issue = whole ? goalIssue(goal, main) : MALFORMED;
    if (issue !== null) {
        issues.set('goal', issue);
    }

    return whole ? goal : null;
}

/** The main question as chosen (null: the first recommendation) and its goal, with their issues added. */
export function parseMain(
    raw: Record<string, unknown>,
    sections: readonly Section[],
    issues: Issues,
): Main {
    const chosen = chosenMain(raw['mainQuestionKey'] ?? null, sections, issues);
    const goal = raw['goal'] ?? null;
    if (chosen === null) {
        return { mainQuestionKey: null, goal: null };
    }

    return {
        mainQuestionKey: chosen.key,
        goal: goal === null ? null : checkedGoal(goal, chosen.main, issues),
    };
}
