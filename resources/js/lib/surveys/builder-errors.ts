import type { SurveyDefinition } from '@/lib/survey-definition';

const QUESTION = /^definition\.sections\.(\d+)\.questions\.(\d+)(?:\.|$)/;
const SECTION = /^definition\.sections\.(\d+)(?:\.|$)/;
const FIELD = /^definition\.fields\.(\d+)(?:\.|$)/;
const MAIN = /^definition\.(?:mainQuestionKey|goal)$/;

/** Where each kind of path points, most specific first: a question, a section, a field, the main question and goal (`main`). */
const TARGETS: [
    RegExp,
    (sent: SurveyDefinition, at: number[]) => string | undefined,
][] = [
    [
        QUESTION,
        (sent, [section = -1, question = -1]) =>
            sent.sections[section]?.questions[question]?.key,
    ],
    [SECTION, (sent, [section = -1]) => sent.sections[section]?.key],
    [FIELD, (sent, [field = -1]) => sent.fields[field]?.key],
    [MAIN, () => 'main'],
];

/** The key a path of an error points at in the definition that was sent, or null. */
function keyAt(path: string, sent: SurveyDefinition): string | null {
    for (const [pattern, target] of TARGETS) {
        const found = pattern.exec(path);
        if (found !== null) {
            return target(sent, found.slice(1).map(Number)) ?? null;
        }
    }

    return null;
}

/**
 * The errors of a save (`definition.sections.0.questions.2.options`…) by the key of the question, section or field they
 * were sent as, read against the definition sent: a card moved since still gets its own. What points at no part of it
 * (the size of the whole survey, a section gone) goes under `definition`.
 */
export function errorsByKey(
    errors: Readonly<Record<string, string>>,
    sent: SurveyDefinition,
): Record<string, string[]> {
    const found: Record<string, string[]> = {};
    for (const [path, message] of Object.entries(errors)) {
        if (path === 'definition' || path.startsWith('definition.')) {
            const key = keyAt(path, sent) ?? 'definition';
            found[key] = [...(found[key] ?? []), message];
        }
    }

    return found;
}
