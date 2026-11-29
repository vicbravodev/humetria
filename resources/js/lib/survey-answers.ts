import { visibleSections } from '@/lib/survey-definition';
import type {
    Question,
    Section,
    SurveyDefinition,
} from '@/lib/survey-definition';

/**
 * What a person marked on the survey screens, by question key: a choice or a text as a string (OTHER when they chose
 * «Otra»), several choices as a list, a scale or a recommendation as a number, a matrix as one number per statement (null
 * while unanswered), a number or a date as typed. What they wrote in «Otra» lives apart, by question key.
 */
export type Answer = string | number | string[] | (number | null)[];
export type Answers = Readonly<Record<string, Answer>>;
export type OtherTexts = Readonly<Record<string, string>>;

/** The value of «Otra», as App\Modules\Surveys\Support\AnswerSheet::OTHER. */
export const OTHER = '__other__';
export const REQUIRED = 'Esta pregunta es obligatoria.';
const MATRIX = 'Responda cada afirmación con un valor de 1 a 5.';
const OTHER_TEXT = 'Escriba su respuesta en «Otra».';

type Sent = string | number | { other: string };
/** What the server reads for one question (AnswerSheet). */
export type SentAnswer = Sent | (Sent | null)[];

function choice(value: string, other: string | undefined): Sent {
    return value === OTHER ? { other: other ?? '' } : value;
}

function typedNumber(value: string): number | string {
    const number = Number(value);

    return Number.isFinite(number) ? number : value;
}

/** What the server reads for one question, or undefined when it was left blank. */
function sent(
    question: Question,
    answer: Answer | undefined,
    other: string | undefined,
): SentAnswer | undefined {
    if (answer === undefined) {
        return undefined;
    }
    if (typeof answer === 'number') {
        return answer;
    }
    if (typeof answer === 'string') {
        if (answer.trim() === '') {
            return undefined;
        }

        return question.type === 'number'
            ? typedNumber(answer.trim())
            : choice(answer, other);
    }

    return answer.some((item) => item !== null)
        ? answer.map((item) =>
              typeof item === 'string' ? choice(item, other) : item,
          )
        : undefined;
}

function asked(question: Question): boolean {
    return question.type !== 'info';
}

/** The answers to send: only the questions of the sections these answers show, none left blank. */
export function answerPayload(
    definition: SurveyDefinition,
    answers: Answers,
    others: OtherTexts,
): Record<string, SentAnswer> {
    const shown = new Set(visibleSections(definition, answers));
    const payload: Record<string, SentAnswer> = {};
    definition.sections
        .filter((section) => shown.has(section.key))
        .flatMap((section) => section.questions.filter(asked))
        .forEach((question) => {
            const value = sent(
                question,
                answers[question.key],
                others[question.key],
            );
            if (value !== undefined) {
                payload[question.key] = value;
            }
        });

    return payload;
}

function chose(answer: Answer | undefined, value: string): boolean {
    return (
        answer === value ||
        (Array.isArray(answer) && answer.some((item) => item === value))
    );
}

/** Why one question of a section cannot go yet, or null. */
function issue(
    question: Question,
    answer: Answer | undefined,
    other: string | undefined,
): string | null {
    const value = sent(question, answer, other);
    if (value === undefined) {
        return question.required ? REQUIRED : null;
    }
    if (Array.isArray(answer) && answer.some((item) => item === null)) {
        return MATRIX;
    }

    return chose(answer, OTHER) && (other ?? '').trim() === ''
        ? OTHER_TEXT
        : null;
}

/**
 * What stops a section from going on, by question key: a required question left blank, a matrix half answered, «Otra»
 * without its text. The rest the server says when it is sent.
 */
export function sectionIssues(
    section: Section,
    answers: Answers,
    others: OtherTexts,
): Record<string, string> {
    const issues: Record<string, string> = {};
    section.questions.filter(asked).forEach((question) => {
        const found = issue(
            question,
            answers[question.key],
            others[question.key],
        );
        if (found !== null) {
            issues[question.key] = found;
        }
    });

    return issues;
}

/** The number of each question of section `key`, counting the questions of the sections shown before it; info blocks have none. */
export function questionNumbers(
    shown: Section[],
    key: string,
): Record<string, number> {
    const numbers: Record<string, number> = {};
    let count = 0;
    for (const section of shown) {
        for (const question of section.questions.filter(asked)) {
            count += 1;
            if (section.key === key) {
                numbers[question.key] = count;
            }
        }
        if (section.key === key) {
            break;
        }
    }

    return numbers;
}
