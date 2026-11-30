import { parseQuestion } from '@/lib/survey-definition-question';
import type { ParseContext, Question } from '@/lib/survey-definition-question';
import {
    INVALID_KEY,
    isKey,
    list,
    MALFORMED,
    record,
    trimmed,
} from '@/lib/survey-definition-raw';
import type { Issues } from '@/lib/survey-definition-raw';

/** Mirror of Section and VisibilityRule in App\Modules\Surveys\Support\Definition. */
export type VisibilityRule = { questionKey: string; equals: string };
export type Section = {
    key: string;
    title: string;
    visibleWhen: VisibilityRule | null;
    questions: Question[];
};

function parseRule(
    value: unknown,
    path: string,
    issues: Issues,
): VisibilityRule | null {
    if (value === null || value === undefined) {
        return null;
    }
    const raw = record(value);
    const questionKey = raw?.['questionKey'];
    const equals = raw?.['equals'];
    if (typeof questionKey !== 'string' || typeof equals !== 'string') {
        issues.set(path, MALFORMED);

        return null;
    }

    return { questionKey, equals };
}

/** Checks the rule against the questions of the sections before its own. */
export function checkRule(
    rule: VisibilityRule,
    path: string,
    context: { earlier: Map<string, Question>; issues: Issues },
): void {
    const question = context.earlier.get(rule.questionKey);
    if (question === undefined) {
        context.issues.set(
            path,
            'La regla debe usar una pregunta de una sección anterior.',
        );

        return;
    }
    const answers = ruleAnswers(question);
    if (answers === null) {
        context.issues.set(
            path,
            'La regla solo puede usar una pregunta de opción única o de sí/no.',
        );
    } else if (!answers.includes(rule.equals)) {
        context.issues.set(
            `${path}.equals`,
            'Elige una respuesta de esa pregunta.',
        );
    }
}

/** The answers a rule may wait for, or null when its question cannot carry a rule. */
function ruleAnswers(question: Question): string[] | null {
    if (question.type === 'yes_no') {
        return ['yes', 'no'];
    }

    return question.type === 'single_choice' ? question.options : null;
}

/** Checks the key and title of a section; its title, or null when it is not text. */
function heading(
    raw: Record<string, unknown>,
    path: string,
    issues: Issues,
): string | null {
    // Null is an empty title, as in PHP (ConvertEmptyStringsToNull turns '' into null).
    const title = trimmed(raw['title'] ?? '');
    if (!isKey(raw['key'], 's')) {
        issues.set(`${path}.key`, INVALID_KEY);
    }
    if (title === null) {
        issues.set(`${path}.title`, MALFORMED);
    }

    return title;
}

/**
 * The section at path (with the issues of its parts added), or null when it has no key or title to stand on. Kept with
 * its valid questions even when some fail: the rules of later sections still find them.
 */
export function parseSection(
    value: unknown,
    path: string,
    context: ParseContext,
): Section | null {
    const raw = record(value);
    const rawQuestions = list(raw?.['questions']);
    if (raw === null || rawQuestions === null) {
        context.issues.set(
            raw === null ? path : `${path}.questions`,
            MALFORMED,
        );

        return null;
    }

    const key = raw['key'];
    const title = heading(raw, path, context.issues);
    const questions = rawQuestions.map((question, index) =>
        parseQuestion(question, `${path}.questions.${index}`, context),
    );
    if (
        rawQuestions.every((question) => record(question)?.['type'] === 'info')
    ) {
        context.issues.set(
            `${path}.questions`,
            'Agrega al menos una pregunta a la sección.',
        );
    }
    const visibleWhen = parseRule(
        raw['visibleWhen'],
        `${path}.visibleWhen`,
        context.issues,
    );

    return typeof key === 'string' && title !== null
        ? {
              key,
              title,
              visibleWhen,
              questions: questions.filter((question) => question !== null),
          }
        : null;
}

/** The keys its raw questions claim, readable or not. */
export function rawQuestionKeys(value: unknown): string[] {
    return (list(record(value)?.['questions']) ?? [])
        .map((question) => record(question)?.['key'])
        .filter((key) => typeof key === 'string');
}
