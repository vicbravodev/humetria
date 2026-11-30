import {
    distinctTexts,
    EMPTY_TEXT,
    INVALID_KEY,
    isKey,
    list,
    MALFORMED,
    record,
    text,
} from '@/lib/survey-definition-raw';
import type { Issues } from '@/lib/survey-definition-raw';

/** Mirror of App\Modules\Surveys\Support\Definition\Question::parse(). */
export const QUESTION_TYPES = [
    'single_choice',
    'multiple_choice',
    'scale',
    'matrix',
    'recommend',
    'short_text',
    'long_text',
    'yes_no',
    'number',
    'date',
    'info',
] as const;

export type QuestionType = (typeof QUESTION_TYPES)[number];
export type SurveyMode = 'anonymous' | 'identified';

type QuestionBase = { key: string; title: string; required: boolean };
export type ChoiceQuestion = QuestionBase & {
    type: 'single_choice' | 'multiple_choice';
    options: string[];
    allowOther: boolean;
};
export type ScaleQuestion = QuestionBase & {
    type: 'scale';
    scaleLabels: [string, string];
};
export type MatrixQuestion = QuestionBase & {
    type: 'matrix';
    rows: string[];
    scaleLabels: [string, string];
};
/** «Desde» and «Hasta»: none when null (a definition saved before bounds existed has neither); max is never under min. */
export type NumberQuestion = QuestionBase & {
    type: 'number';
    min: number | null;
    max: number | null;
};
export type PlainQuestion = QuestionBase & {
    type: Exclude<
        QuestionType,
        'single_choice' | 'multiple_choice' | 'scale' | 'matrix' | 'number'
    >;
};
export type Question =
    | ChoiceQuestion
    | ScaleQuestion
    | MatrixQuestion
    | NumberQuestion
    | PlainQuestion;

export type ParseContext = { mode: SurveyMode; issues: Issues };
type TypedContext = ParseContext & { type: QuestionType };

const IDENTIFIED_ONLY_TYPE =
    'Este tipo de pregunta solo está disponible en encuestas identificadas.';
const IDENTIFIED_ONLY_OTHER =
    '«Otra» solo está disponible en encuestas identificadas.';

function questionType(value: unknown): QuestionType | null {
    return QUESTION_TYPES.find((type) => type === value) ?? null;
}

/** Number and date only in an identified survey, like QuestionType::allowedIn(). */
export function allowedIn(type: QuestionType, mode: SurveyMode): boolean {
    return mode === 'identified' || (type !== 'number' && type !== 'date');
}

function allowOther(
    value: unknown,
    path: string,
    context: ParseContext,
): boolean {
    if (typeof value !== 'boolean') {
        context.issues.set(path, MALFORMED);

        return false;
    }
    if (value && context.mode === 'anonymous') {
        context.issues.set(path, IDENTIFIED_ONLY_OTHER);
    }

    return value;
}

function scaleLabels(
    value: unknown,
    path: string,
    issues: Issues,
): [string, string] | null {
    const labels = list(value);
    const low = text(labels?.[0]);
    const high = text(labels?.[1]);
    if (
        labels === null ||
        labels.length !== 2 ||
        low === null ||
        high === null
    ) {
        issues.set(path, 'Escribe las dos etiquetas de la escala.');

        return null;
    }

    return [low, high];
}

function checkCommon(
    raw: Record<string, unknown>,
    path: string,
    context: TypedContext,
): void {
    const { issues, type, mode } = context;
    const required = raw['required'];
    if (!isKey(raw['key'], 'q')) {
        issues.set(`${path}.key`, INVALID_KEY);
    }
    if (!allowedIn(type, mode)) {
        issues.set(`${path}.type`, IDENTIFIED_ONLY_TYPE);
    }
    if (text(raw['title']) === null) {
        issues.set(`${path}.title`, EMPTY_TEXT);
    }
    if (typeof required !== 'boolean') {
        issues.set(`${path}.required`, MALFORMED);
    } else if (required && type === 'info') {
        issues.set(
            `${path}.required`,
            'Un bloque informativo no puede ser obligatorio.',
        );
    }
}

function choice(
    raw: Record<string, unknown>,
    path: string,
    context: ParseContext,
): { options: string[]; allowOther: boolean } {
    return {
        options: distinctTexts(raw['options'], `${path}.options`, {
            limits: {
                min: 2,
                max: 20,
                countMessage: 'Agrega de 2 a 20 opciones.',
                repeatedMessage: 'Hay opciones repetidas.',
            },
            issues: context.issues,
        }),
        allowOther: allowOther(
            raw['allowOther'],
            `${path}.allowOther`,
            context,
        ),
    };
}

function matrixRows(
    raw: Record<string, unknown>,
    path: string,
    issues: Issues,
): string[] {
    return distinctTexts(raw['rows'], `${path}.rows`, {
        limits: {
            min: 2,
            max: 15,
            countMessage: 'Agrega de 2 a 15 afirmaciones.',
            repeatedMessage: 'Hay afirmaciones repetidas.',
        },
        issues,
    });
}

function bound(value: unknown, path: string, issues: Issues): number | null {
    if (value === undefined || value === null) {
        return null;
    }
    if (typeof value !== 'number') {
        issues.set(path, MALFORMED);

        return null;
    }

    return value;
}

function bounds(
    raw: Record<string, unknown>,
    path: string,
    issues: Issues,
): { min: number | null; max: number | null } {
    const min = bound(raw['min'], `${path}.min`, issues);
    const max = bound(raw['max'], `${path}.max`, issues);
    if (min !== null && max !== null && min > max) {
        issues.set(`${path}.max`, '«Hasta» no puede ser menor que «Desde».');
    }

    return { min, max };
}

function build(
    raw: Record<string, unknown>,
    path: string,
    context: TypedContext & { base: QuestionBase },
): Question | null {
    const { base, type, issues } = context;
    if (type === 'single_choice' || type === 'multiple_choice') {
        return { ...base, type, ...choice(raw, path, context) };
    }
    if (type === 'number') {
        return { ...base, type, ...bounds(raw, path, issues) };
    }
    if (type !== 'matrix' && type !== 'scale') {
        return { ...base, type };
    }
    const rows = type === 'matrix' ? matrixRows(raw, path, issues) : [];
    const labels = scaleLabels(
        raw['scaleLabels'],
        `${path}.scaleLabels`,
        issues,
    );
    if (labels === null) {
        return null;
    }

    return type === 'matrix'
        ? { ...base, type, rows, scaleLabels: labels }
        : { ...base, type, scaleLabels: labels };
}

/** The question at path, or null (with its issues added) when it does not hold. */
export function parseQuestion(
    value: unknown,
    path: string,
    context: ParseContext,
): Question | null {
    const raw = record(value);
    if (raw === null) {
        context.issues.set(path, MALFORMED);

        return null;
    }
    const type = questionType(raw['type']);
    if (type === null) {
        context.issues.set(`${path}.type`, 'El tipo de pregunta no es válido.');

        return null;
    }

    const before = context.issues.size;
    checkCommon(raw, path, { ...context, type });
    const key = raw['key'];
    const title = text(raw['title']);
    const required = raw['required'];
    const base =
        isKey(key, 'q') && title !== null && typeof required === 'boolean'
            ? { key, title, required }
            : null;
    const question = build(raw, path, {
        ...context,
        type,
        base: base ?? { key: '', title: '', required: false },
    });

    return base !== null && context.issues.size === before ? question : null;
}
