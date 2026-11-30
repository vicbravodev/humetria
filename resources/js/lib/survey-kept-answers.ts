import type { Answer, Answers } from '@/lib/survey-answers';
import type { SurveyDefinition } from '@/lib/survey-definition';

/** What a person writes: it never waits on the device, as a shared phone would leave it in view. */
const WRITTEN = new Set(['short_text', 'long_text', 'info']);

/** Where the closed answers of a personal link wait on the phone, by the address it sends to (one per invitation). */
export function keptAnswersKey(submitUrl: string): string {
    return `humetria:survey:${submitUrl}:surveys`;
}

function closedKeys(definition: SurveyDefinition): Set<string> {
    return new Set(
        definition.sections
            .flatMap((section) => section.questions)
            .filter((question) => !WRITTEN.has(question.type))
            .map((question) => question.key),
    );
}

function isAnswer(value: unknown): value is Answer {
    if (typeof value === 'string' || typeof value === 'number') {
        return true;
    }

    return (
        Array.isArray(value) &&
        (value.every((item) => typeof item === 'string') ||
            value.every((item) => item === null || typeof item === 'number'))
    );
}

/** What of the answers waits on the phone: what the person marked, never what they wrote (texts and «Otra» stay in memory). */
export function keptAnswers(
    definition: SurveyDefinition,
    answers: Answers,
): Answers {
    const closed = closedKeys(definition);

    return Object.fromEntries(
        Object.entries(answers).filter(([key]) => closed.has(key)),
    );
}

/** The answers kept on the phone, if they are what this survey could have written: anything else is dropped. */
export function readKeptAnswers(
    text: string | null,
    definition: SurveyDefinition,
): Answers {
    let parsed: unknown;
    try {
        parsed = JSON.parse(text ?? '');
    } catch {
        return {};
    }
    if (
        typeof parsed !== 'object' ||
        parsed === null ||
        Array.isArray(parsed)
    ) {
        return {};
    }
    const closed = closedKeys(definition);

    return Object.fromEntries(
        Object.entries(parsed).filter(
            ([key, value]) => closed.has(key) && isAnswer(value),
        ),
    );
}
